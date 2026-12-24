# Feedback, notifications and sounds

Owner: notifications module. Everything works **offline**: tones are synthesised with the Web Audio API (no audio files, no CDN) and live delivery uses
Server-Sent Events from the same server (no Reverb, no websocket service).

## 1. Which channel for which message

| Situation | Shown as | Sound |
|---|---|---|
| Saved / created / sent | toast (`useToast().success`, or `Flash::success()` on the server) | success: rising two-note chime |
| Heads-up, soft problem | toast warning (`Flash::warning()`) | warning: mid beating tone pair |
| FYI | toast info (`Flash::info()`) | info: soft single ping |
| Validation failure (422 / Inertia `errors`) | field errors under the inputs + first field focused | warning |
| Business-rule refusal (`RuleViolation`) | rule modal (blurred backdrop) | warning |
| Failure the user must read (500, save failed) | error modal (`useDialog().error(err)` / `Flash::error()`) | error: low double buzz |
| 403 permission | modal (`errors.forbidden`) | warning |
| 419 / 401 session expired | "session expired" modal | warning |
| Network failure on a request | error modal "server could not be reached" | error |
| Device offline | `OfflineBanner` (top strip) + sound, toast "Back online" | warning / info |
| Live event from the server (payment received ...) | toast with an "Open" action + item in the bell | by level; **urgent** = bright three-note |

Rules of thumb: success is a toast, anything that needs attention is a modal, never `alert()`. A background failure (autosave) may use `toast.error`.
The cue plays when the toast/dialog is shown (`lib/feedback.ts: cue()` is called by `ToastProvider` and `DialogProvider`), so no module has to think about sound.

## 2. Server side

```php
use App\Support\Flash;

Flash::success(__('Student admitted.'));           // also: error / warning / info
return redirect()->route('students.show', $s);

return Flash::back('warning', __('Fee changed since you opened this page.'));   // back() with a flash
return Flash::route('students.index', 'success', __('Saved.'));                 // redirect()->route() with a flash
throw new RuleViolation('seat_unavailable', __('Room A is full.'));              // rule modal (unchanged)
```
`HandleInertiaRequests` shares `flash {success, error, warning, info, rule}`. `FlashBridge` shows each flash once. JSON endpoints keep returning
`422 {message, errors}` / `422 {message, reason}` and the UI helpers (`useApiForm`, `dialog.error`) classify them (`classifyFailure()` in `lib/feedback.ts`).

## 3. Sounds (`lib/sound.ts`)

| Level | Earcon |
|---|---|
| success | C5 then G5, sine, rising |
| error | 155 Hz sawtooth, two short pulses (double buzz) |
| warning | 392 + 415 Hz triangle together (beating pair) |
| info | A5 sine ping, quiet |
| urgent | C6, E6, G6 triangle arpeggio (payment received) |

* Audio is unlocked by the first pointer / key / touch event (autoplay policy). Before that nothing plays (the "Test sound" buttons are gestures).
* Bursts are throttled (one chirp per 350 ms; urgent always cuts through).
* Preferences (`/notifications/settings`): sound on/off, volume 0-100, **quiet mode** (only error + urgent, half volume), per-type mute, **reduce motion**
  (`html[data-reduce-motion]`, same effect as the OS setting). Stored in `user_notification_preferences` (per user) and mirrored in localStorage `ims.feedback`
  so the first sound after a reload is right. `PUT /notifications/preferences` saves; `GET /notifications` returns them with the feed.
* Muted / quiet users get no sound for their own toasts either. The user who performs an action is not notified of it (`Notifier::toPermission(..., excludeActor: true)`).
* Test: `npm run test:sound` (mocked AudioContext), `npm run notifications:screenshots` (fake AudioContext inside a real browser).

## 4. Notifications backend

* Table `notifications` (Laravel database notifications) + `level`, `branch_id`, `dedupe_key` (migration `2027_01_08_000001`). Unique per `(user, dedupe_key)`.
* `App\Notifications\ImsNotification(level, title{en,ur}, body{en,ur}, url, icon, companyId, branchId, dedupeKey)`, levels `success|error|warning|info|urgent`.
* Send: `app(Notifier::class)->toPermission('payments.view', $companyId, $branchId, $notification)` (users of the company holding the permission and working in that
  branch) or `->toUsers($users, $n)`. Wrap listener bodies in `Notifier::safely(fn () => ...)`: a notification problem must never break a business flow.
* Routes (signed-in user only, filtered by user **and** company, foreign id = 404; no permission middleware by design):
  `GET /notifications` (page, or JSON with `Accept: application/json`: `{data, meta, unread, preferences}`; `?level=&unread=1&per_page=`),
  `POST /notifications/{uuid}/read`, `POST /notifications/read-all`, `DELETE /notifications/{uuid}`, `GET|PUT /notifications/preferences`,
  `GET /notifications/settings` (page), `GET /notifications/stream` (SSE).
* **Stream**: `event: notification` (+ `event: count`), id = created_at cursor (`Last-Event-ID` resumes), heartbeat comment every round (a closed tab frees its worker within 2 s). Each request is held
  `notifications.sse_seconds` (25) then ends and `EventSource` reconnects. On the PHP built-in server without `PHP_CLI_SERVER_WORKERS` (or `IMS_SSE_SECONDS=0`) it answers
  once with `event: fallback` and the browser polls `GET /notifications` every 25 s (also after 4 consecutive SSE errors; it tries the stream again after 2 minutes).
  A browser holds ONE stream for all its tabs (Web Locks leader, BroadcastChannel relay), and the server holds at most `notifications.sse_max` (`IMS_SSE_MAX`, 2)
  at a time so that streams never use up the PHP-FPM pool (Herd: 5 workers); further browsers poll. Raise it with `pm.max_children`; behind nginx `X-Accel-Buffering: no` is already sent.
* Event listeners (`App\Listeners\Notifications\CreateNotifications`, registered by class-string in `NotificationServiceProvider`, skipped if the event class does not exist):

  | Event | Recipients | Level |
  |---|---|---|
  | `PaymentPosted` | `payments.collect` or `payments.void` of that branch (not the actor) | urgent |
  | `StudentAdmitted` | `students.update` of that branch (managers, receptionists) | success |
  | `CertificateIssued` | `certificates.view` of that branch | success |
  | `LifecycleEvent` row "enrolled" | `enrollments.view` of that branch (not the actor) | success |
  | `LifecycleEvent` row with a changed student status | `lifecycle.manage` of that branch (not the actor) | by status |
  | `PayrollRun` created (draft) | `payroll.approve` of that branch (not the actor) | urgent |
  | late fees applied (`LateFeeService`) | `invoices.view`, one per branch and day | warning |
  | `InvoiceRepriced` | `invoices.view`, one per branch and day | warning |

* Enrolments and status changes go through `NotificationDigest`: what one request, command or job collects is sent when it ends, several of a kind as ONE summary
  (freezing 200 students = one line, for managers and for each teacher).

* Scheduled `ims:notifications:scan` (hourly, idempotent through dedupe keys): failed messages (24 h) -> `messages.view` (error), overdue invoices -> `cashbook.close` (warning),
  slots with <= 2 free seats in the next 14 days -> `enrollments.create` (warning), applied fee revisions -> `fees.view` (info).
  `ims:notifications:prune` (daily): read rows older than 45 days, any row older than 180 days.

## 5. UI

* `components/notifications/NotificationBell` (bell + badge + dropdown, mounts `FeedbackRuntime`): grouped by day, mark read / all, remove, filters behind the filter button,
  "See all" -> `/notifications`. On phones the panel spans the screen. `FeedbackRuntime` unlocks audio, runs the live store (`lib/notifications.ts`) and plays cues for
  Inertia validation errors, HTTP failures, network loss/return.
* Pages: `Notifications/Index` (`/notifications`), `Notifications/Settings` (`/notifications/settings`, the "Sound and alerts" section; a settings menu may link to it).
* Strings: `lib/i18n/notifications.{en,ur}.ts` (`notif.*`).

## 6. Not done / limits

No browser push (needs a service and a network); no per-event opt-out beyond muting a level's sound; seat warnings run hourly, not at the moment a slot fills.

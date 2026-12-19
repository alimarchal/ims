<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;

/**
 * The one way controllers talk to the user after a redirect. The UI shows them consistently (docs/ui/feedback.md):
 *   success / info / warning -> toast (with its own sound),  error -> blocking modal,  rule -> business-rule modal.
 *
 *     Flash::success(__('Student admitted.'));
 *     return back();
 *     // or: return Flash::back('error', __('Could not save.'));  // (success|error|warning|info)
 */
final class Flash
{
    public const TYPES = ['success', 'error', 'warning', 'info'];

    public static function success(string $message): void
    {
        session()->flash('success', $message);
    }

    public static function error(string $message): void
    {
        session()->flash('error', $message);
    }

    public static function warning(string $message): void
    {
        session()->flash('warning', $message);
    }

    public static function info(string $message): void
    {
        session()->flash('info', $message);
    }

    /** Business-rule refusal (shown in the rule modal). Prefer `throw new RuleViolation(...)`, which does this for you. */
    public static function rule(string $reason, string $message): void
    {
        session()->flash('rule', ['reason' => $reason, 'message' => $message]);
    }

    /** `back()` with one flash message. */
    public static function back(string $type, string $message): RedirectResponse
    {
        return self::to(back(), $type, $message);
    }

    /** `redirect()->route(...)` with one flash message. */
    public static function route(string $route, string $type, string $message, array $params = []): RedirectResponse
    {
        return self::to(redirect()->route($route, $params), $type, $message);
    }

    public static function to(RedirectResponse $response, string $type, string $message): RedirectResponse
    {
        abort_unless(in_array($type, self::TYPES, true), 500, 'Unknown flash type.');

        return $response->with($type, $message);
    }
}

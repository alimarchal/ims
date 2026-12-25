<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Notifications\Notifier;
use App\Support\NotificationPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Server-Sent Events: new notifications of the signed-in user while the app is open (no Reverb/websocket needed).
 *
 * Works with PHP-FPM / Apache: the request is held for `notifications.sse_seconds` (default 25), polling the DB every
 * `notifications.sse_interval` seconds (2) with a heartbeat comment, then ends; EventSource reconnects by itself with `Last-Event-ID`
 * (= created_at cursor), so nothing is missed or repeated. Where holding a request would block the server (PHP built-in server
 * without PHP_CLI_SERVER_WORKERS, or sse_seconds = 0) it answers once with `event: fallback` and the client polls every 25 s.
 *
 * A held request occupies one PHP worker. So that streams can never use up the pool (Herd has 5 workers), at most `notifications.sse_max`
 * are held at a time on this server; everybody else gets `fallback` with "busy" and polls, trying again later. A browser opens one stream
 * for all its tabs (lib/notifications.ts).
 */
class StreamController extends Controller
{
    public function __construct(private readonly Notifier $notifier) {}

    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $cursor = $this->cursor($request);
        $hold = $this->holdSeconds();
        $interval = max(1, (int) config('notifications.sse_interval', 2));
        $request->session()->save(); // release the session before a long response
        $slot = $hold > 0 ? $this->slot($hold) : null;
        $busy = $hold > 0 && $slot === null;
        $hold = $busy ? 0 : $hold;

        $response = new StreamedResponse(function () use ($user, $cursor, $hold, $interval, $slot, $busy): void {
            try { // whatever fails from here on, the place is given back
                @ini_set('zlib.output_compression', '0');
                // drop the web server's output buffers so events leave at once; tests capture the stream in their own buffer
                if (! app()->runningUnitTests()) {
                    while (ob_get_level() > 0) {
                        @ob_end_flush();
                    }
                    // per-request limit for the long-held connection; never in tests (it would arm a timer for the whole PHPUnit run)
                    set_time_limit($hold + 10);
                    ignore_user_abort(true); // a closed tab ends the loop below, which then gives the slot back
                }

                echo "retry: 3000\n\n";
                $this->flush();

                if ($hold === 0) {
                    $cursor = $this->emit($user, $cursor);
                    echo "event: fallback\ndata: ".json_encode(['poll' => 25, 'busy' => $busy])."\n\n";
                    $this->flush();

                    return;
                }

                $deadline = microtime(true) + $hold;
                $sent = $this->notifier->inbox($user)->whereBetween('created_at', [$this->saved($cursor, 10), $this->saved($cursor)])->pluck('id')->all();

                while (microtime(true) < $deadline && ! connection_aborted()) {
                    $cursor = $this->emit($user, $cursor, $sent);
                    // PHP only notices a closed tab when it writes: a comment every round frees the worker within one interval
                    echo ": heartbeat\n\n";
                    $this->flush();
                    sleep($interval);
                }

                echo "event: bye\ndata: {}\n\n";
                $this->flush();
            } finally {
                $slot?->release();
            }
        });

        $response->headers->add(['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no', 'Connection' => 'keep-alive']);

        return $response;
    }

    /** One of the `sse_max` places for held streams, or null when all are taken (the lock expires by itself if PHP dies). */
    private function slot(int $hold): ?Lock
    {
        for ($i = 1, $max = max(0, (int) config('notifications.sse_max', 2)); $i <= $max; $i++) {
            $lock = Cache::lock("ims:sse:slot:{$i}", $hold + 15);
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    /**
     * The cursor as created_at is saved (application time zone, no offset). A row gets its time when it is written but shows up when
     * its transaction commits, maybe a little later: $lookback seconds earlier finds it.
     */
    private function saved(string $cursor, int $lookback = 0): string
    {
        return CarbonImmutable::parse($cursor)->setTimezone(config('app.timezone'))->subSeconds($lookback)->format('Y-m-d H:i:s.u');
    }

    /**
     * Emit every notification newer than the cursor; returns the new cursor (ISO timestamp with microseconds).
     *
     * @param  list<string>|null  $sent  ids already sent on this connection: with it, rows committed late are found too
     */
    private function emit(User $user, string $cursor, ?array &$sent = null): string
    {
        $rows = $this->notifier->inbox($user)->where('created_at', '>', $this->saved($cursor, $sent === null ? 0 : 10))
            ->when($sent, fn ($q, $ids) => $q->whereNotIn('id', $ids))->orderBy('created_at')->orderBy('id')->limit(50)->get();

        foreach ($rows as $row) {
            $cursor = max($cursor, CarbonImmutable::parse($row->created_at)->setTimezone('UTC')->format('Y-m-d\TH:i:s.uP'));
            if ($sent !== null) {
                $sent[] = $row->id;
            }
            echo "event: notification\nid: {$cursor}\ndata: ".json_encode(NotificationPresenter::row($row), JSON_UNESCAPED_UNICODE)."\n\n";
        }

        if ($rows->isNotEmpty()) {
            $unread = $this->notifier->inbox($user)->whereNull('read_at')->count();
            echo "event: count\ndata: {\"unread\":{$unread}}\n\n";
        }

        $this->flush();

        return $cursor;
    }

    private function cursor(Request $request): string
    {
        $raw = $request->header('Last-Event-ID') ?: $request->query('after');

        try {
            if (is_string($raw) && $raw !== '') {
                return CarbonImmutable::parse($raw)->setTimezone('UTC')->format('Y-m-d\TH:i:s.uP');
            }
        } catch (\Throwable) {
            // bad cursor: start from now
        }

        return CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.uP');
    }

    private function holdSeconds(): int
    {
        $seconds = max(0, min((int) config('notifications.sse_seconds', 25), 55));
        $builtIn = PHP_SAPI === 'cli-server' && ! getenv('PHP_CLI_SERVER_WORKERS');

        return $builtIn ? 0 : $seconds;
    }

    private function flush(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    }
}

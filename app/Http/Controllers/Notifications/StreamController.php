<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Notifications\Notifier;
use App\Support\NotificationPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Server-Sent Events: new notifications of the signed-in user while the app is open (no Reverb/websocket needed).
 *
 * Works with PHP-FPM / Apache: the request is held for `notifications.sse_seconds` (default 25), polling the DB every
 * `notifications.sse_interval` seconds (2) with a heartbeat comment, then ends; EventSource reconnects by itself with `Last-Event-ID`
 * (= created_at cursor), so nothing is missed or repeated. Where holding a request would block the server (PHP built-in server
 * without PHP_CLI_SERVER_WORKERS, or sse_seconds = 0) it answers once with `event: fallback` and the client polls every 25 s.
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

        $response = new StreamedResponse(function () use ($user, $cursor, $hold, $interval): void {
            @ini_set('zlib.output_compression', '0');
            // drop the web server's output buffers so events leave at once; tests capture the stream in their own buffer
            if (! app()->runningUnitTests()) {
                while (ob_get_level() > 0) {
                    @ob_end_flush();
                }
                // per-request limit for the long-held connection; never in tests (it would arm a timer for the whole PHPUnit run)
                set_time_limit($hold + 10);
            }

            echo "retry: 3000\n\n";
            $this->flush();

            if ($hold === 0) {
                $cursor = $this->emit($user, $cursor);
                echo "event: fallback\ndata: {\"poll\":25}\n\n";
                $this->flush();

                return;
            }

            $deadline = microtime(true) + $hold;
            $lastBeat = microtime(true);

            while (microtime(true) < $deadline && ! connection_aborted()) {
                $before = $cursor;
                $cursor = $this->emit($user, $cursor);

                if ($cursor === $before && microtime(true) - $lastBeat >= 10) {
                    echo ": heartbeat\n\n";
                    $this->flush();
                    $lastBeat = microtime(true);
                }

                sleep($interval);
            }

            echo "event: bye\ndata: {}\n\n";
            $this->flush();
        });

        $response->headers->add(['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no', 'Connection' => 'keep-alive']);

        return $response;
    }

    /** Emit every notification newer than the cursor; returns the new cursor (ISO timestamp with microseconds). */
    private function emit(User $user, string $cursor): string
    {
        $rows = $this->notifier->inbox($user)->where('created_at', '>', $cursor)->orderBy('created_at')->orderBy('id')->limit(50)->get();

        foreach ($rows as $row) {
            $cursor = CarbonImmutable::parse($row->created_at)->format('Y-m-d\TH:i:s.uP');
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
                return CarbonImmutable::parse($raw)->format('Y-m-d\TH:i:s.uP');
            }
        } catch (\Throwable) {
            // bad cursor: start from now
        }

        return CarbonImmutable::now()->format('Y-m-d\TH:i:s.uP');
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

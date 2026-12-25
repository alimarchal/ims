<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Double-submit guard for every state-changing web request (a double click on "Collect", a retried request on a flaky
 * connection, a re-sent form): the same signed-in user sending the same method + URL + body again within the window gets the
 * FIRST request's response replayed (redirect or JSON) instead of a second receipt / enrolment / payroll payment.
 *
 * - Concurrent duplicates are serialized by a cache lock: the second waits for the first, then replays its result.
 * - An explicit `X-Idempotency-Key` header (any client may send one) replaces the body fingerprint and lives longer.
 * - Saving something else in between ends the memory: off, on, off again (or discard, then upload the same file) is no accident.
 *   Not where money is written (MONEY): there the same request within the window is always a repeat.
 * - Only successful outcomes are remembered: validation errors and refused business rules can be fixed and sent again, and so can a
 *   bulk action that reports `failed` > 0 (its service skips what is already done).
 * Business code keeps its own guards (row locks, status checks, unique keys); this layer only stops accidental repeats.
 */
class PreventDuplicateSubmissions
{
    private const EXCLUDED = ['login', 'logout', 'two-factor-challenge', 'forgot-password', 'reset-password', 'locale', 'notifications/*',
        '*/preview', // read-only previews must always show the present state
        'branch/switch']; // kept in the session: a replayed answer would leave a second device of the same person in the old branch

    private const MONEY = ['payments', 'payments/*/refund', '*apply-credit/*', 'enrollments', 'accounting/money-in', 'accounting/money-out',
        'accounting/transfers', 'accounting/journals', 'payroll/*/pay', 'payroll/*/pay-all', 'payroll/*advances', 'payroll/*/security-refund'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $window = (int) config('ims.security.duplicate_window', 15);

        if ($user === null || $window <= 0 || $request->isMethodSafe() || $request->is(...self::EXCLUDED)) {
            return $next($request);
        }

        $explicit = $request->header('X-Idempotency-Key');
        $explicit = is_string($explicit) && preg_match('/^[A-Za-z0-9_-]{16,80}$/', $explicit) === 1 ? $explicit : null;
        $key = 'submit:'.$user->getAuthIdentifier().':'.($explicit !== null ? 'k:'.$explicit : hash('sha256', $this->fingerprint($request)));
        $ttl = $explicit !== null ? 3600 : $window;

        $last = 'submit-last:'.$user->getAuthIdentifier();
        $always = $explicit !== null || $request->is(...self::MONEY);
        $hit = fn (bool $waited = false) => $waited || $always || Cache::get($last) === $key ? Cache::get($key) : null;

        if (($found = $hit()) !== null) {
            return $this->replay($found);
        }

        $lock = Cache::lock($key.':lock', 60);

        try {
            if ($waited = ! $lock->get()) {
                $lock->block(30);
            }
        } catch (LockTimeoutException) {
            return $next($request);
        }

        try {
            if (($found = $hit($waited)) !== null) {
                return $this->replay($found);
            }

            $response = $next($request);

            if ($this->succeeded($request, $response)) {
                Cache::put($last, $key, $ttl);
                if (($stored = $this->store($response)) !== null) {
                    Cache::put($key, $stored, $ttl);
                }
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function fingerprint(Request $request): string
    {
        $files = collect($request->allFiles())->flatten()->map(fn ($f) => $f->getClientOriginalName().':'.$f->getSize().':'.@hash_file('xxh3', $f->getRealPath()))->all();

        return $request->method().' '.$request->path().' '.json_encode([$request->except(['_token', '_method']), $files]);
    }

    private function succeeded(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return false;
        }
        if ($response instanceof JsonResponse && (int) (((array) $response->getData(true))['failed'] ?? 0) > 0) {
            return false;
        }
        $session = $request->hasSession() ? $request->session() : null;

        return ! ($session?->has('errors') || $session?->has('rule') || $session?->has('error'));
    }

    /** @return array{type: string, status: int, body?: string, location?: string, headers?: array<string, string>}|null */
    private function store(Response $response): ?array
    {
        if ($response instanceof RedirectResponse) {
            return ['type' => 'redirect', 'status' => $response->getStatusCode(), 'location' => $response->getTargetUrl()];
        }
        if ($response instanceof JsonResponse) {
            return ['type' => 'json', 'status' => $response->getStatusCode(), 'body' => (string) $response->getContent()];
        }

        return null; // streamed / file / page responses are not replayed (the business guards still apply)
    }

    private function replay(array $hit): Response
    {
        $response = $hit['type'] === 'redirect'
            ? new RedirectResponse($hit['location'], $hit['status'])
            : JsonResponse::fromJsonString($hit['body'], $hit['status']);
        $response->headers->set('X-Idempotent-Replay', '1');

        return $response;
    }
}

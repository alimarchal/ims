<?php

namespace App\Support\Session;

use App\Http\Middleware\ResolveTenant;
use Illuminate\Session\ExistenceAwareInterface;
use Illuminate\Support\Facades\DB;
use SessionHandlerInterface;

/**
 * A session is written as a whole at the end of a request. Two requests of one browser run side by side (the bell, a slow page and a click), so the
 * one that ends last would put back the branch or language it had loaded, although another one has changed it: the next entry went into the
 * wrong branch. Here a request in the background only keeps the session alive, and every other one keeps a choice made meanwhile.
 */
final class ParallelSessionHandler implements ExistenceAwareInterface, SessionHandlerInterface
{
    private const CHOICES = [ResolveTenant::SESSION_BRANCH, 'locale'];

    private readonly SessionHandlerInterface $real;

    /** @param array<string, mixed> $loaded the session as this request found it */
    public function __construct(SessionHandlerInterface $handler, private readonly array $loaded, private readonly bool $background)
    {
        // one process may serve many requests with the same session store: never wrap the wrapper of the request before
        $this->real = $handler instanceof self ? $handler->real : $handler;
    }

    /** Signing in gives the session a new id: the database handler must know that this id has no row yet, or nothing is stored. */
    public function setExists($value): static
    {
        if ($this->real instanceof ExistenceAwareInterface) {
            $this->real->setExists($value);
        }

        return $this;
    }

    public function open(string $path, string $name): bool
    {
        return $this->real->open($path, $name);
    }

    public function close(): bool
    {
        return $this->real->close();
    }

    public function read(string $id): string|false
    {
        return $this->real->read($id);
    }

    public function write(string $id, string $data): bool
    {
        if ($this->background) {
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))->where('id', $id)->update(['last_activity' => now()->getTimestamp()]);
            }

            return true;
        }

        return $this->real->write($id, $this->keepChoices($id, $data));
    }

    private function keepChoices(string $id, string $data): string
    {
        $json = config('session.serialization', 'php') === 'json';
        $decode = fn (string $s): mixed => $json ? json_decode($s, true) : @unserialize($s);
        $mine = $decode($data);
        $now = $decode((string) $this->real->read($id));

        if (! is_array($mine) || ! is_array($now)) {
            return $data; // a new session, or an encrypted one
        }

        $changed = false;
        foreach (self::CHOICES as $key) {
            $was = $this->loaded[$key] ?? null;
            // changed by somebody else and not by this request
            if (array_key_exists($key, $now) && array_key_exists($key, $this->loaded) && $now[$key] !== $was && ($mine[$key] ?? null) === $was) {
                $mine[$key] = $now[$key];
                $changed = true;
            }
        }

        return $changed ? ($json ? json_encode($mine) : serialize($mine)) : $data;
    }

    public function destroy(string $id): bool
    {
        return $this->real->destroy($id);
    }

    public function gc(int $max_lifetime): int|false
    {
        return $this->real->gc($max_lifetime);
    }
}

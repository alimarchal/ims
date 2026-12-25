<?php

namespace App\Support\Database;

use Illuminate\Database\ConcurrencyErrorDetector;
use Throwable;

/** Two people wrote the same rows at the same moment and the database stopped one of them (deadlock, or waited too long for a lock). */
final class Concurrency
{
    public static function caused(Throwable $e): bool
    {
        return (string) $e->getCode() === '55P03' || (new ConcurrencyErrorDetector)->causedByConcurrencyError($e);
    }
}

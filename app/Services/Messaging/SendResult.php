<?php

namespace App\Services\Messaging;

/** Outcome of a driver call. manual = nothing was sent, staff must act (wa.me link mode). */
final class SendResult
{
    private function __construct(
        public readonly string $state, // sent | failed | retry | manual
        public readonly ?string $providerId = null,
        public readonly ?string $error = null,
    ) {}

    public static function sent(?string $providerId = null): self
    {
        return new self('sent', $providerId);
    }

    /** Permanent failure (bad number, rejected template): do not retry. */
    public static function failed(string $error): self
    {
        return new self('failed', null, mb_substr($error, 0, 480));
    }

    /** Transient failure (network, 429, 5xx): retried with backoff. */
    public static function retry(string $error): self
    {
        return new self('retry', null, mb_substr($error, 0, 480));
    }

    public static function manual(): self
    {
        return new self('manual');
    }
}

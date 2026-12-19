<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business rule said no (not a bug, not a validation error on one field). Rendered by bootstrap/app.php as:
 *  - JSON / API: HTTP 422 {"message": "...", "reason": "stable_code"}
 *  - Inertia / browser: redirect back with flash `rule` = {reason, message} -> the UI shows a blurred modal.
 *
 *     throw new RuleViolation('fee_rate_overlap', __('A rate already exists for this period.'));
 */
class RuleViolation extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly array $context = [], public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function because(string $reason, string $message, array $context = []): self
    {
        return new self($reason, $message, $context);
    }
}

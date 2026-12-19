<?php

namespace App\Http\Requests\Concerns;

use App\Support\Validation\Normalize;

/**
 * For FormRequests: declare `protected function normalize(): array { return ['phone' => 'phone', 'cnic' => 'cnic']; }` and the
 * input is canonicalised before the rules run (see App\Support\Validation\Normalize for the kinds).
 */
trait NormalizesInput
{
    /** @return array<string, string> */
    abstract protected function normalize(): array;

    protected function normalizeInput(): void
    {
        Normalize::request($this, $this->normalize());
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeInput();
    }
}

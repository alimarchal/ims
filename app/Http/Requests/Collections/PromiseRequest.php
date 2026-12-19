<?php

namespace App\Http\Requests\Collections;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** "Will pay on <date>": a student (and optionally one of their invoices), a date from today up to 90 days ahead, a short note. */
class PromiseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('collections.promise') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = CarbonImmutable::today();

        return [
            'student_id' => ['required', 'uuid'],
            'invoice_id' => ['nullable', 'uuid'],
            'promised_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays(90)->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}

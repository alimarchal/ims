<?php

namespace App\Http\Requests\Lifecycle;

use App\Services\Lifecycle\LifecycleService;
use App\Services\Lifecycle\StudentStatusService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Change status of one or many students: preview (ids or list filters) and apply (the ids the preview returned). */
class StudentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: permission:lifecycle.manage
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $preview = $this->routeIs('lifecycle.students.preview');

        return [
            'student_ids' => [$preview ? 'required_unless:all,true' : 'required', 'array', 'min:1', 'max:'.StudentStatusService::LIMIT],
            'student_ids.*' => ['uuid', 'distinct'],
            // all = every student matching the list filters (no filters = every student, if they are few enough)
            'all' => $preview ? ['nullable', 'boolean'] : ['prohibited'],
            'filters' => $preview ? ['nullable', 'array', 'max:12'] : ['prohibited'],
            'filters.*' => ['nullable', 'string', 'max:2000'],
            'action' => [$preview ? 'nullable' : 'required', 'string', Rule::in(LifecycleService::ACTIONS)],
            'effective_on' => ['nullable', 'date_format:Y-m-d'],
            'return_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_on'],
            'reason' => [$preview ? 'nullable' : 'required', 'string', 'min:3', 'max:255'],
            'enrollment_ids' => ['nullable', 'array', 'min:1', 'max:20'],
            'enrollment_ids.*' => ['uuid', 'distinct'],
            // re-join: another room and other hours than before the break (both or neither)
            'room_id' => ['nullable', 'uuid', 'required_with:slot_ids', Rule::prohibitedIf($this->input('action') !== 'rejoin' || count((array) $this->input('student_ids')) !== 1)],
            'slot_ids' => ['nullable', 'array', 'min:1', 'max:12', 'required_with:room_id'],
            'slot_ids.*' => ['uuid', 'distinct'],
            'confirm_count' => ['nullable', 'integer'],
        ];
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_values($this->validated('student_ids') ?? []);
    }
}

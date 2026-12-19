<?php

namespace App\Http\Requests\Certificates;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:attendance.mark` + ItemAccess scope
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item' => [Rule::requiredIf(! $this->routeIs('certificates.attendance.mark-all')), 'nullable', 'uuid'],
            'room' => [Rule::requiredIf($this->routeIs('certificates.attendance.mark-all')), 'nullable', 'uuid'],
            'slot' => [Rule::requiredIf($this->routeIs('certificates.attendance.mark-all')), 'nullable', 'uuid'],
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(AttendanceStatus::values())],
        ];
    }
}

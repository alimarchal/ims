<?php

namespace App\Http\Requests\Crm;

use App\Models\Crm\Appointment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: appointments.manage
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(Appointment::KINDS)],
            'lead_id' => ['nullable', 'uuid'],
            'student_id' => ['nullable', 'uuid'],
            'contact_name' => ['nullable', 'string', 'max:120', 'required_without_all:lead_id,student_id'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'between:5,600'],
            'staff_id' => ['nullable', 'integer'],
            'room_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
            'remind_before_minutes' => ['nullable', 'integer', 'between:5,10080'],
            'branch_id' => ['nullable', 'uuid'],
        ];
    }
}

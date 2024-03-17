<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreStudentMarksRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {

        return [
            'fee_schedule_id' => 'nullable|exists:fee_schedules,id',
            'teacher_id' => 'nullable|exists:teachers,id',
            'student_class_start_time' => 'nullable|date_format:H:i',
            'student_class_end_time' => 'nullable|date_format:H:i',
            'theory' => 'nullable|numeric|min:0',
            'practical' => 'nullable|numeric|min:0',
            'viva' => 'nullable|numeric|min:0',
            'assignment' => 'nullable|numeric|min:0',
            'attendance' => 'nullable|numeric|min:0',
            'others' => 'nullable|numeric|min:0',
        ];
    }


    public function messages(): array
    {
        return [
            'fee_schedule_id.exists' => 'The selected fee schedule does not exist.',
            'teacher_id.exists' => 'The selected teacher does not exist.',
            'student_class_start_time.date_format' => 'The start time must be in the format HH:MM.',
            'student_class_end_time.date_format' => 'The end time must be in the format HH:MM.',
            'theory.numeric' => 'Theory marks must be a number.',
            'practical.numeric' => 'Practical marks must be a number.',
            'viva.numeric' => 'Viva marks must be a number.',
            'assignment.numeric' => 'Assignment marks must be a number.',
            'attendance.numeric' => 'Attendance marks must be a number.',
            'others.numeric' => 'Marks for others must be a number.',
            // Numeric minimum value messages
            '*.min' => 'The value must be at least 0.',
            // Nullable fields custom messages (if needed)
            // '*.nullable' => 'This field is optional.', // Uncomment if you want to provide a message for nullable fields
        ];
    }
}

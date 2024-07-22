<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAuditObservationRequest extends FormRequest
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
            'branch_id' => 'required|exists:branches,id',
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'title' => 'required',
            'description' => 'required',
            'assigned_to' =>  'required|exists:users,id',
            'due_date' => 'required',
            'type' => 'required',
            'priority' => 'required',
            'status' => 'required',
        ];
    }
}

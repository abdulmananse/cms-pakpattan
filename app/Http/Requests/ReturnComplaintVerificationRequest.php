<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReturnComplaintVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supervisor_remarks' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'supervisor_remarks.required' => 'Mandatory remarks/instructions are required when returning a complaint to the department.',
            'supervisor_remarks.min' => 'Please provide clear instructions (at least 5 characters) for the department.',
        ];
    }
}

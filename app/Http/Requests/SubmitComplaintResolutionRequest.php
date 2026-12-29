<?php

namespace App\Http\Requests;

use App\Models\Complaint;
use Illuminate\Foundation\Http\FormRequest;

class SubmitComplaintResolutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Complaint|null $complaint */
        $complaint = $this->route('complaint');
        $requiresVerification = $complaint instanceof Complaint && $complaint->requiresSupervisorVerification();

        if ($requiresVerification) {
            return [
                'remarks' => ['required', 'string', 'max:1200'],
                'attachment' => [
                    'required',
                    'file',
                    'max:15360',
                    'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,ppt,pptx,mp4,mov,avi,mkv,webm',
                ],
                'attachment_2' => [
                    'nullable',
                    'file',
                    'max:15360',
                    'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,ppt,pptx,mp4,mov,avi,mkv,webm',
                ],
            ];
        }

        // Preserve existing permissive behavior for verification-disabled sources
        return [
            'remarks' => ['nullable', 'string', 'max:1250'],
            'attachment' => ['nullable', 'file'],
            'attachment_2' => ['nullable', 'file'],
        ];
    }

    public function messages(): array
    {
        return [
            'remarks.required' => 'Resolution remarks are required before submitting for supervisor verification.',
            'attachment.required' => 'Primary supporting evidence attachment is required.',
        ];
    }
}

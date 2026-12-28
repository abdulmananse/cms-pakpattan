<?php

namespace App\Http\Requests;

use App\Models\Complaint;
use App\Policies\ComplaintPolicy;
use Illuminate\Foundation\Http\FormRequest;

class ApproveComplaintVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Complaint|null $complaint */
        $complaint = $this->route('complaint');
        $isOverride = $complaint instanceof Complaint
            && $this->user()
            && ComplaintPolicy::isSuperAdminOverride($this->user(), $complaint);

        return [
            'supervisor_remarks' => $isOverride
                ? ['required', 'string', 'min:5', 'max:2000']
                : ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'supervisor_remarks.required' => 'Override remarks are mandatory when approving as a Super Admin emergency override.',
            'supervisor_remarks.min' => 'Please provide at least 5 characters explaining the Super Admin emergency override.',
        ];
    }
}

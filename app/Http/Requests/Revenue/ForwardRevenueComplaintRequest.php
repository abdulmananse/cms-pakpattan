<?php

namespace App\Http\Requests\Revenue;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ForwardRevenueComplaintRequest extends FormRequest
{
    public function authorize(): bool
    {
        $complaint = $this->route('revenue_complaint') ?? $this->route('complaint');
        return $complaint && $complaint->canBeForwardedBy($this->user());
    }

    public function rules(): array
    {
        return [
            'recipient_id' => [
                'required',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $recipient = User::find($value);

                    if (!$recipient || (int) $recipient->is_active !== 1) {
                        $fail('The selected recipient must be an active user.');
                        return;
                    }

                    $isAuthorizedRecipient = $recipient->hasAnyRole([
                        'Revenue Department',
                        'Revenue Department Admin',
                        'Super Admin',
                    ])
                        || $recipient->can('Land Revenue Matters Access')
                        || $recipient->can('Revenue Matters Access');

                    if (!$isAuthorizedRecipient) {
                        $fail('The selected recipient must be an authorized Land Revenue Matters officer.');
                    }
                },
            ],
            'instructions' => ['required', 'string'],
            'attachments.*' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $complaint = $this->route('revenue_complaint') ?? $this->route('complaint');
            if ($complaint && (int) $this->recipient_id === (int) $complaint->current_holder_id) {
                $validator->errors()->add('recipient_id', 'Cannot forward the complaint to yourself.');
            }
        });
    }
}

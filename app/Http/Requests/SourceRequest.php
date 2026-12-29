<?php

namespace App\Http\Requests;

use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class SourceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = [
            'name' => 'required|max:100|unique:sources,name,' . @$this->source->id,
            'ordering' => 'nullable|integer|min:0|max:127',
        ];

        $user = Auth::user();
        if ($user && ($user->hasRole('Super Admin') || $user->can('Sources Verification Configure'))) {
            $source = $this->route('source');
            $hasPendingVerification = $source instanceof Source
                && $this->has('verification_config_present')
                && $source->awaiting_verification_complaints()->exists();

            $rules['requires_verification'] = 'nullable|boolean';
            $rules['primary_supervisor_id'] = [
                $hasPendingVerification ? 'required' : 'nullable',
                'required_if:requires_verification,1',
                'integer',
                'exists:users,id',
                function ($attribute, $value, $fail) {
                    if (empty($value)) {
                        return;
                    }
                    $supervisor = User::find($value);
                    if (!$supervisor || !$supervisor->is_active) {
                        $fail('The selected primary supervisor must be an active user.');
                        return;
                    }
                    if ($supervisor->hasRole('Complainant') || $supervisor->role === 'Complainant') {
                        $fail('A Complainant account cannot be assigned as a source supervisor.');
                        return;
                    }
                    if ($supervisor->isRevenueOnly()) {
                        $fail('A Land Revenue-only account cannot be assigned as a General CMS source supervisor.');
                    }
                },
            ];
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'primary_supervisor_id.required' => 'Cannot remove the primary supervisor while complaints are awaiting supervisor verification for this source. Assign another active supervisor instead.',
            'primary_supervisor_id.required_if' => 'A primary supervisor must be selected when supervisor verification is enabled.',
            'primary_supervisor_id.exists' => 'The selected primary supervisor does not exist.',
        ];
    }

    protected function prepareForValidation()
    {
        $user = Auth::user();
        if ($user && ($user->hasRole('Super Admin') || $user->can('Sources Verification Configure'))) {
            if ($this->has('verification_config_present')) {
                $this->merge([
                    'requires_verification' => $this->boolean('requires_verification') ? 1 : 0,
                    'primary_supervisor_id' => $this->filled('primary_supervisor_id')
                        ? (int) $this->input('primary_supervisor_id')
                        : null,
                ]);
            }
        }
    }
}

<?php

namespace App\Features\AdminDisputes;

use App\Models\Dispute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveDisputeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('investigate', $this->route('dispute')) ?? false;
    }

    public function rules(): array
    {
        $action = $this->route('caseAction');

        return ['expected_version' => ['required', 'integer', 'min:0', 'max:4294967294'], 'confirmed' => ['accepted'],
            'reason' => ['required', 'string', 'min:20', 'max:3000', 'regex:/\S/u'],
            'outcome' => [Rule::requiredIf(in_array($action, ['resolve', 'dismiss'], true)), 'nullable', Rule::in(array_keys(Dispute::OUTCOMES))],
            'response_party' => [Rule::requiredIf($action === 'request-response'), 'nullable', Rule::in(['complainant', 'respondent'])],
            'priority' => ['nullable', Rule::in(['normal', 'high', 'urgent'])]];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }
}

<?php

namespace App\Features\Disputes;

use Illuminate\Foundation\Http\FormRequest;

class DisputeContributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->routeIs('disputes.evidence.store') ? 'uploadEvidence' : 'respond', $this->route('dispute')) ?? false;
    }

    public function rules(): array
    {
        return ['expected_version' => ['required', 'integer', 'min:0', 'max:4294967294']] + ($this->routeIs('disputes.evidence.store')
            ? ['evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096']]
            : ['message' => ['required', 'string', 'min:10', 'max:4000', 'regex:/\S/u']]);
    }
}

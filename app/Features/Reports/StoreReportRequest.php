<?php

namespace App\Features\Reports;

use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() && in_array($this->user()->account_type, ['customer', 'provider'], true);
    }

    public function rules(): array
    {
        return ['target_type' => ['required', Rule::in(['user', 'task'])], 'target_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(array_keys(Report::REASONS))],
            'description' => ['required', 'string', 'min:20', 'max:3000', 'regex:/\S/u']];
    }
}

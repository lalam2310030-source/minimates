<?php

namespace App\Features\TaskProgress;

use App\Models\TaskAssignment;
use Illuminate\Foundation\Http\FormRequest;

class ProgressActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = TaskAssignment::findOrFail($this->route('assignment'));
        $ability = $this->route()->defaults['progressAction'];

        return $this->user()->can($ability, $assignment);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('note'))) {
            $this->merge(['note' => trim($this->input('note'))]);
        }
    }

    public function rules(): array
    {
        $needsNote = in_array($this->route()->defaults['progressAction'], ['addProgress', 'submitCompletion', 'requestRevision'], true);

        return [
            'version' => ['required', 'integer', 'min:0', 'max:4294967294'],
            'note' => $needsNote ? ['required', 'string', 'min:10', 'max:5000', 'regex:/[^\s\p{Z}\x{200B}\x{FEFF}]/u'] : ['prohibited'],
        ];
    }
}

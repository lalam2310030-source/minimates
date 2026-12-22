<?php

namespace App\Features\TaskAssignment;

use App\Models\TaskAssignment;
use Illuminate\Foundation\Http\FormRequest;

class AcknowledgeAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = TaskAssignment::findOrFail($this->route('assignment'));

        return $this->user()?->can('acknowledge', $assignment) ?? false;
    }

    public function rules(): array
    {
        return ['confirmed' => ['required', 'accepted']];
    }
}

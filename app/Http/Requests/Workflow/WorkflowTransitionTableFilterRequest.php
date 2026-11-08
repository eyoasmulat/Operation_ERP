<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class WorkflowTransitionTableFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflow.view') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'string', 'max:64'],
            'to' => ['nullable', 'string', 'max:64'],
            'search' => ['nullable'],
        ];
    }

    /**
     * @return array{
     *     from?: ?string,
     *     to?: ?string
     * }
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return array_filter([
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ], fn ($val) => $val !== null && $val !== '' && $val !== '__all__');
    }
}

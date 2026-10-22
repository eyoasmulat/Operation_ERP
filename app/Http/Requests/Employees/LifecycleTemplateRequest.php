<?php

namespace App\Http\Requests\Employees;

use App\Models\EmployeeLifecycleCase;
use App\Services\Employees\EmployeeLifecycleTemplateService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LifecycleTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => EmployeeLifecycleTemplateService::normalizeCode($this->input('code'))]);
        }

        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }

        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description')) ?: null]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $current = $this->route('lifecycleTemplate');
        $type = $this->input('type') ?? $current?->type;

        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('employee_lifecycle_templates', 'code')
                    ->where(fn ($q) => $q->where('type', $type))
                    ->ignore($current),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['sometimes', 'boolean'],
            'steps' => ['required', 'array', 'min:1'],
            'steps.*.title' => ['required', 'string', 'max:255'],
            'steps.*.is_required' => ['required', 'boolean'],
        ];

        if ($this->isMethod('POST')) {
            $rules['type'] = ['required', Rule::in([EmployeeLifecycleCase::ONBOARDING, EmployeeLifecycleCase::OFFBOARDING])];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'steps.required' => 'Add at least one step to the checklist.',
            'steps.min' => 'Add at least one step to the checklist.',
            'steps.*.title.required' => 'Each step needs a title.',
        ];
    }
}

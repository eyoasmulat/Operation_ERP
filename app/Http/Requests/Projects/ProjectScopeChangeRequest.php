<?php

namespace App\Http\Requests\Projects;

use App\Models\ProjectScopeChange;
use Illuminate\Foundation\Http\FormRequest;

class ProjectScopeChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (manageScope)
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $project = $this->route('project');

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'business_justification' => ['required', 'string', 'max:5000'],
            'requested_planned_end_date' => ['nullable', 'date', $project?->start_date ? 'after_or_equal:'.$project->start_date->toDateString() : 'date'],
        ];

        foreach (array_keys(ProjectScopeChange::IMPACTS) as $impact) {
            $rules[$impact] = ['nullable', 'string', 'max:3000'];
        }

        return $rules;
    }
}

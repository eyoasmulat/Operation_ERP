<?php

namespace App\Http\Requests\Projects;

use App\Models\ProjectRisk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectRiskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (manageRisks)
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        [$min, $max] = (array) config('projects.risks.scale', [1, 5]);

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['nullable', 'string', Rule::in((array) config('projects.risks.categories'))],
            'probability' => ['required', 'integer', "min:{$min}", "max:{$max}"],
            'impact' => ['required', 'integer', "min:{$min}", "max:{$max}"],
            'status' => ['nullable', Rule::in(ProjectRisk::STATUSES)],
            'owner_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
            'mitigation_plan' => ['nullable', 'string', 'max:5000'],
            'contingency_plan' => ['nullable', 'string', 'max:5000'],
            'target_resolution_date' => ['nullable', 'date'],
            // Why the risk was accepted or closed, or what changed in its assessment.
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

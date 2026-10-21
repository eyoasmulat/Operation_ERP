<?php

namespace App\Services\Employees;

use App\Models\EmployeeDocument;
use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeLifecycleEvent;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTrainingRecord;
use App\Models\User;

/**
 * The extra HR data on the employee page: lifecycle cases, training, documents and history.
 * Every block is filtered by what the viewer may see; nothing sensitive is ever sent otherwise.
 */
final class EmployeeHrPanel
{
    public function __construct(
        private readonly EmployeeLifecycleTemplateService $templates,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $actor, EmployeeProfile $employee): array
    {
        $editable = ! $employee->trashed();
        $can = [
            'onboard' => $editable && $actor->can('onboard', $employee),
            'offboard' => $editable && $actor->can('offboard', $employee),
            'manageLifecycleTemplates' => $actor->can('employees.manage_lifecycle_templates'),
            'viewDepartureReason' => $actor->can('viewDepartureReason', $employee),
            'manageTraining' => $editable && $actor->can('manageTraining', $employee),
            'viewDocuments' => $actor->can('viewDocuments', $employee),
            'manageDocuments' => $editable && $actor->can('manageDocuments', $employee),
        ];

        $cases = $employee->lifecycleCases()
            ->with(['steps', 'template:id,name,code'])
            ->latest('id')
            ->get()
            ->map(fn (EmployeeLifecycleCase $case) => [
                'id' => $case->id,
                'type' => $case->type,
                'status' => $case->status,
                'template' => $case->template === null ? null : [
                    'id' => $case->template->id,
                    'name' => $case->template->name,
                    'code' => $case->template->code,
                ],
                'effective_date' => $case->effective_date?->toDateString(),
                'reason' => $can['viewDepartureReason'] ? $case->reason : null,
                'notes' => $case->notes,
                'completed_at' => $case->completed_at?->toIso8601String(),
                'steps' => $case->steps->map(fn ($step) => [
                    'id' => $step->id,
                    'title' => $step->title,
                    'is_required' => $step->is_required,
                    'completed_at' => $step->completed_at?->toIso8601String(),
                ])->all(),
                'progress' => [
                    'required_total' => $case->steps->where('is_required', true)->count(),
                    'required_done' => $case->steps->where('is_required', true)->whereNotNull('completed_at')->count(),
                    'optional_total' => $case->steps->where('is_required', false)->count(),
                    'optional_done' => $case->steps->where('is_required', false)->whereNotNull('completed_at')->count(),
                ],
            ])->all();

        $history = $actor->can('update', $employee)
            ? EmployeeLifecycleEvent::query()
                ->where('employee_profile_id', $employee->getKey())
                ->with('actor:id,name')
                ->latest('id')->limit(30)->get()
                ->map(fn (EmployeeLifecycleEvent $e) => [
                    'id' => $e->id,
                    'action' => $e->action,
                    'actor' => $e->actor?->name,
                    'details' => $e->details,
                    'at' => $e->created_at?->toIso8601String(),
                ])->all()
            : [];

        $hasUnit = $employee->organizational_unit_id !== null;
        $hasJobTitle = trim((string) $employee->job_title) !== '';

        return [
            'cases' => $cases,
            'assignment' => [
                'has_unit' => $hasUnit,
                'has_job_title' => $hasJobTitle,
                'ready_for_onboarding' => $hasUnit && $hasJobTitle,
            ],
            'training' => EmployeeTrainingRecord::query()
                ->where('employee_profile_id', $employee->getKey())
                ->orderByDesc('completed_on')->orderByDesc('id')->get()
                ->map(fn (EmployeeTrainingRecord $t) => [
                    'id' => $t->id,
                    'kind' => $t->kind,
                    'title' => $t->title,
                    'provider' => $t->provider,
                    'completed_on' => $t->completed_on?->toDateString(),
                    'expires_on' => $t->expires_on?->toDateString(),
                    'notes' => $t->notes,
                ])->all(),
            'documents' => $can['viewDocuments']
                ? EmployeeDocument::query()
                    ->where('employee_profile_id', $employee->getKey())
                    ->latest('id')->get()
                    ->map(fn (EmployeeDocument $d) => [
                        'id' => $d->id,
                        'category' => $d->category,
                        'title' => $d->title,
                        'original_name' => $d->original_name,
                        'size' => $d->size,
                        'expires_on' => $d->expires_on?->toDateString(),
                    ])->all()
                : null,
            'document_rules' => [
                'max_kb' => (int) config('hr.documents.max_kb'),
                'mimes' => (array) config('hr.documents.mimes'),
            ],
            'history' => $history,
            'templates' => [
                'onboarding' => $can['onboard'] ? $this->templates->optionsFor(EmployeeLifecycleCase::ONBOARDING) : [],
                'offboarding' => $can['offboard'] ? $this->templates->optionsFor(EmployeeLifecycleCase::OFFBOARDING) : [],
            ],
            'can' => $can,
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Authorization\AccessResolver;
use App\Authorization\UnitLeadScope;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Employees\EmployeeRequest;
use App\Models\EmployeeProfile;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\ResourceShare;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Employees\EmployeeHrPanel;
use App\Services\Employees\EmployeeService;
use App\Services\Settings\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class EmployeeController extends AccessController
{
    private const SENSITIVE = EmployeeService::SENSITIVE_FIELDS;

    private const STATUS_SUGGESTIONS = [
        'active',
        'onboarding',
        'on_leave',
        'terminated',
    ];

    public function __construct(
        private readonly EmployeeService $employees,
        private readonly EmployeeHrPanel $hrPanel,
        private readonly SettingsService $settings,
        private readonly UnitLeadScope $leadScope,
        private readonly AccessResolver $access,
        private readonly AccountService $accounts,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        $search = Str::lower(trim((string) $request->query('search', '')));
        $status = trim((string) $request->query('status', ''));
        $unit = $request->integer('unit') ?: null;

        $archived = $request->boolean('archived')
            && $actor->can('employees.delete');

        $base = fn (): Builder => EmployeeProfile::query()
            ->accessibleBy($actor, 'employees.view');

        $employees = $base()
            ->with([
                'organizationalUnit:id,name',
                'manager:id,full_name',
            ])
            ->when($archived, fn (Builder $q) => $q->onlyTrashed())
            ->when($search !== '', fn (Builder $q) => $q->where(
                fn (Builder $w) => $w
                    ->whereRaw('LOWER(full_name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(employee_number) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(work_email) LIKE ?', ["%{$search}%"])
            ))
            ->when(
                $status !== '',
                fn (Builder $q) => $q->where('employment_status', $status)
            )
            ->when(
                $unit !== null,
                fn (Builder $q) => $q->where('organizational_unit_id', $unit)
            )
            ->orderBy('full_name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (EmployeeProfile $e) => [
                'id' => $e->id,
                'employee_number' => $e->employee_number,
                'full_name' => $e->full_name,
                'job_title' => $e->job_title,
                'employment_status' => $e->employment_status,
                'unit' => $e->organizationalUnit?->name,
                'manager' => $e->manager?->full_name,
                'has_login' => $e->user_id !== null,
                'archived' => $e->deleted_at !== null,
            ]);

        return Inertia::render('employees/index', [
            'employees' => $employees,

            'filters' => [
                'search' => $search,
                'status' => $status,
                'unit' => $unit,
                'archived' => $archived,
            ],

            'units' => OrganizationalUnit::query()
                ->when(
                    $actor->can('own_employees.view')
                        && ! $this->access->capable($actor, 'employees.view', includeImplied: false),
                    fn (Builder $query) => $query->whereIn(
                        'id',
                        OrganizationalUnit::expandWithDescendants($this->leadScope->ledUnitIds($actor)),
                    ),
                )
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                ])
                ->all(),

            'statuses' => $this->statuses($base()),

            'can' => [
                'create' => $actor->can('create', EmployeeProfile::class),
                'viewArchived' => $actor->can('employees.delete'),
                'manageLifecycleTemplates' => $actor->can(
                    'employees.manage_lifecycle_templates'
                ),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(
        Request $request,
        EmployeeProfile $employee
    ): Response {
        return $this->form($request, $employee);
    }

    public function show(
        Request $request,
        EmployeeProfile $employee
    ): Response {
        $actor = $request->user();

        $canViewSensitive = $actor->can('viewSensitive', $employee);

        if ($canViewSensitive) {
            app(AuditAccessLogger::class)->viewed(
                'employee_profile.sensitive_viewed',
                $employee,
                $actor
            );
        }

        $canManageSharing = $actor->can('access_sharing.manage')
            && ! $employee->trashed();

        $employee->load([
            'organizationalUnit:id,name',
            'manager:id,full_name',
            'user:id,name,email,deactivated_at,invited_at,invitation_accepted_at',
        ]);

        return Inertia::render('employees/show', [
            'employee' => [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'full_name' => $employee->full_name,
                'work_email' => $employee->work_email,
                'phone' => $employee->phone,
                'job_title' => $employee->job_title,
                'employment_status' => $employee->employment_status,
                'unit' => $employee->organizationalUnit?->name,
                'manager' => $employee->manager === null
                    ? null
                    : [
                        'id' => $employee->manager->id,
                        'full_name' => $employee->manager->full_name,
                    ],
                'start_date' => $employee->start_date?->toDateString(),
                'end_date' => $employee->end_date?->toDateString(),
                'skills' => $employee->skills,
                'archived' => $employee->trashed(),
            ],

            'sensitive' => $canViewSensitive ? [
                'date_of_birth' => $employee->date_of_birth,
                'home_address' => $employee->home_address,
            ] : null,

            'login' => [
                'exists' => $employee->user !== null,
                'status' => $actor->can('accounts.view')
                    ? $employee->user?->accountStatus()
                    : null,
            ],

            'direct_reports' => $employee->directReports()
                ->accessibleBy($actor, 'employees.view')
                ->orderBy('full_name')
                ->get(['id', 'full_name'])
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'full_name' => $e->full_name,
                ])
                ->all(),

            'memberships' => $employee->memberships()
                ->whereNull('ended_at')
                ->with('organizationalUnit:id,name')
                ->get()
                ->map(fn ($m) => [
                    'unit' => $m->organizationalUnit?->name,
                    'is_primary' => $m->is_primary,
                ])
                ->all(),

            'shares' => $canManageSharing
                ? $this->shares($employee)
                : [],

            'share_targets' => $canManageSharing ? [
                'users' => User::query()
                    ->whereNull('deactivated_at')
                    ->where(function (Builder $query) {
                        $query->whereNull('invited_at')
                            ->orWhereNotNull('invitation_accepted_at');
                    })
                    ->orderBy('name')
                    ->limit(500)
                    ->get(['id', 'name', 'email'])
                    ->map(fn ($u) => [
                        'id' => $u->id,
                        'label' => "{$u->name} ({$u->email})",
                    ])
                    ->all(),

                'units' => OrganizationalUnit::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($u) => [
                        'id' => $u->id,
                        'label' => $u->name,
                    ])
                    ->all(),
            ] : [
                'users' => [],
                'units' => [],
            ],

            'can' => [
                'update' => ! $employee->trashed()
                    && $actor->can('update', $employee),

                'delete' => ! $employee->trashed()
                    && $actor->can('delete', $employee),

                'restore' => $employee->trashed()
                    && $actor->can('restore', $employee),

                'manageSharing' => $canManageSharing,

                'inviteLogin' => $employee->user_id === null
                    && ! $employee->trashed()
                    && $actor->can('accounts.create'),
            ],

            'hr' => $this->hrPanel->for($actor, $employee),
        ]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        $draft = new EmployeeProfile([
            'organizational_unit_id' => $data['organizational_unit_id'] ?? null,
        ]);

        abort_unless(
            $actor->can('employees.create', $draft),
            403
        );

        $this->guardSensitiveFields($request, $actor, $draft);

        try {
            $employee = $this->employees->create($data, $actor);

            $message = 'Employee record created.';
            if ($actor->can('accounts.create') && $employee->user_id === null && filled($employee->work_email)) {
                $user = $this->accounts->invite([
                    'name' => $employee->full_name,
                    'email' => $employee->work_email,
                    'employee_profile_id' => $employee->getKey(),
                ], $actor);

                $message .= $this->accounts->sendInvitation($user)
                    ? " Invitation sent to {$user->email}."
                    : ' Login created, but the email could not be sent — use "Resend Invitation".';
            } elseif (! $actor->can('accounts.create')) {
                $message .= ' No invitation sent: you lack accounts.create.';
            }
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('employees.show', $employee)
            ->with('status', $message);
    }

    public function update(
        EmployeeRequest $request,
        EmployeeProfile $employee
    ): RedirectResponse {
        $actor = $request->user();
        $data = $request->validated();

        $newUnit = $data['organizational_unit_id'] ?? null;

        if (
            $newUnit !== null
            && (int) $newUnit !== (int) $employee->organizational_unit_id
        ) {
            $moved = $employee->replicate();
            $moved->organizational_unit_id = (int) $newUnit;

            abort_unless(
                $actor->can('employees.update', $moved),
                403
            );
        }

        $this->guardSensitiveFields($request, $actor, $employee);

        try {
            $this->employees->update($employee, $data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('employees.show', $employee)
            ->with('status', 'Employee record saved.');
    }

    public function destroy(EmployeeProfile $employee): RedirectResponse
    {
        $this->employees->archive($employee);

        return redirect()
            ->route('employees.index')
            ->with(
                'status',
                'Employee record archived. Nothing was deleted, and any login account is unchanged.'
            );
    }

    public function restore(EmployeeProfile $employee): RedirectResponse
    {
        $this->employees->restore($employee);

        return redirect()
            ->route('employees.show', $employee)
            ->with('status', 'Employee record restored.');
    }

    private function guardSensitiveFields(
        Request $request,
        User $actor,
        EmployeeProfile $record
    ): void {
        if ($request->hasAny(self::SENSITIVE)) {
            abort_unless(
                $actor->can('employees.update_sensitive', $record),
                403
            );
        }
    }

    private function form(
        Request $request,
        ?EmployeeProfile $employee
    ): Response {
        $actor = $request->user();

        $canEditSensitive = $employee === null
            ? $actor->can('employees.update_sensitive')
            : $actor->can('viewSensitive', $employee)
                && $actor->can('updateSensitive', $employee);

        $below = $employee === null
            ? []
            : $this->subordinateIds($employee);

        $jobTitles = JobTitle::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        if (
            $employee !== null
            && filled($employee->job_title)
            && ! in_array($employee->job_title, $jobTitles, true)
        ) {
            array_unshift($jobTitles, $employee->job_title);
        }

        $managers = EmployeeProfile::query()
            ->accessibleBy($actor, 'employees.view')
            ->when(
                $employee !== null,
                fn (Builder $q) => $q->whereNotIn(
                    'id',
                    [$employee->id, ...$below]
                )
            )
            ->orderBy('full_name')
            ->get([
                'id',
                'employee_number',
                'full_name',
                'organizational_unit_id',
            ])
            ->map(fn ($e) => [
                'id' => $e->id,
                'label' => "{$e->full_name} ({$e->employee_number})",
                'organizational_unit_id' => $e->organizational_unit_id,
            ])
            ->all();

        $units = OrganizationalUnit::query()
            ->where('is_active', true)
            ->with('lead:id,full_name,employee_number')
            ->orderBy('name')
            ->get(['id', 'name', 'lead_employee_profile_id'])
            ->map(function ($unit) {
                $lead = $unit->lead;

                if ($lead !== null && $lead->trashed()) {
                    $lead = null;
                }

                return [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'lead_employee_profile_id' => $lead?->id,
                    'lead_label' => $lead === null
                        ? null
                        : "{$lead->full_name} ({$lead->employee_number})",
                ];
            })
            ->all();

        return Inertia::render('employees/form', [
            'employee' => $employee === null ? null : [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'full_name' => $employee->full_name,
                'work_email' => $employee->work_email,
                'phone' => $employee->phone,
                'job_title' => $employee->job_title,
                'employment_status' => $employee->employment_status,
                'organizational_unit_id' => $employee->organizational_unit_id,
                'reporting_manager_id' => $employee->reporting_manager_id,
                'start_date' => $employee->start_date?->toDateString(),
                'end_date' => $employee->end_date?->toDateString(),
                'skills' => $employee->skills,
            ],

            'sensitive' => $canEditSensitive && $employee !== null ? [
                'date_of_birth' => $employee->date_of_birth,
                'home_address' => $employee->home_address,
            ] : null,

            'units' => $units,

            'jobTitles' => $jobTitles,

            'managers' => $managers,

            'statuses' => $this->statuses(
                EmployeeProfile::query()->accessibleBy($actor, 'employees.view')
            ),

            'reportingManagerMode' => $this->settings->get(
                'employees.reporting_manager_mode'
            ),

            'can' => [
                'editSensitive' => $canEditSensitive,
            ],
        ]);
    }

    /**
     * @return list<string>
     */
    private function statuses(Builder $accessible): array
    {
        return collect(self::STATUS_SUGGESTIONS)
            ->merge(
                $accessible->withTrashed()
                    ->distinct()
                    ->pluck('employment_status')
            )
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function subordinateIds(EmployeeProfile $employee): array
    {
        $all = [];
        $frontier = [$employee->getKey()];

        while ($frontier !== []) {
            $next = EmployeeProfile::withTrashed()
                ->whereIn('reporting_manager_id', $frontier)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $frontier = array_values(array_diff($next, $all));
            $all = [...$all, ...$frontier];
        }

        return $all;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function shares(EmployeeProfile $employee): array
    {
        $shares = ResourceShare::query()
            ->where('shareable_type', $employee->getMorphClass())
            ->where('shareable_id', $employee->getKey())
            ->with('permission:id,name')
            ->latest('id')
            ->get();

        $users = User::query()
            ->whereIn(
                'id',
                $shares
                    ->where('grantee_type', ResourceShare::GRANTEE_USER)
                    ->pluck('grantee_id')
            )
            ->pluck('name', 'id');

        $units = OrganizationalUnit::query()
            ->whereIn(
                'id',
                $shares
                    ->where('grantee_type', ResourceShare::GRANTEE_UNIT)
                    ->pluck('grantee_id')
            )
            ->pluck('name', 'id');

        return $shares->map(fn (ResourceShare $share) => [
            'id' => $share->id,

            'grantee' => $share->grantee_type === ResourceShare::GRANTEE_USER
                ? ($users[$share->grantee_id] ?? 'Unknown person')
                : 'Unit: '.($units[$share->grantee_id] ?? 'Unknown unit'),

            'permission' => $share->permission->name,
            'expires_at' => $share->expires_at?->toIso8601String(),
            'status' => $share->activityStatus(),
        ])->all();
    }
}

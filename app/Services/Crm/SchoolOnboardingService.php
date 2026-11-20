<?php

namespace App\Services\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\CrmSchool;
use App\Models\CrmSchoolBranch;
use App\Models\CrmSchoolChecklistItem;
use App\Models\CrmSchoolChecklistTemplate;
use App\Models\CrmSchoolStage;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\EmployeeProfile;
use App\Models\Lookup;
use App\Models\Organization;
use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\TaskStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Tasks\TaskService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SchoolOnboardingService
{
    public const ASSIGNABLE_PERMISSIONS = [
        'crm_customers.create',
        'crm_customers.update',
        'crm_customers.assign',
        'crm_customers.view',
        'crm_leads.create',
        'crm_leads.update',
        'crm_leads.assign',
        'crm_leads.view',
    ];

    /**
     * @param  list<int>  $includeUserIds
     * @return Builder<User>
     */
    public static function assignableUsersQuery(array $includeUserIds = []): Builder
    {
        $permissions = self::ASSIGNABLE_PERMISSIONS;

        return User::query()
            ->whereNull('deactivated_at')
            ->where(function (Builder $query) use ($permissions, $includeUserIds): void {
                $query->where(function (Builder $sub) use ($permissions): void {
                    $sub->whereHas('roles.permissions', fn ($p) => $p->whereIn('name', $permissions))
                        ->orWhereHas('permissionGrants', fn ($g) => $g->where('effect', 'allow')
                            ->whereNull('revoked_at')
                            ->whereNull('expires_at')
                            ->whereHas('permission', fn ($p) => $p->whereIn('name', $permissions)))
                        ->orWhereHas('employeeProfile.memberships.roles.permissions', fn ($p) => $p->whereIn('name', $permissions));
                })
                    ->whereDoesntHave('permissionGrants', fn ($g) => $g->where('effect', 'deny')
                        ->whereNull('revoked_at')
                        ->whereNull('expires_at')
                        ->whereHas('permission', fn ($p) => $p->whereIn('name', $permissions)));

                if (! empty($includeUserIds)) {
                    $query->orWhereIn('id', array_values(array_filter($includeUserIds)));
                }
            });
    }

    public static function canUserBeAssigned(?User $user): bool
    {
        if (! $user || $user->deactivated_at !== null) {
            return false;
        }

        foreach (self::ASSIGNABLE_PERMISSIONS as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    public static function isUserIdAssignable(?int $userId): bool
    {
        if (! $userId) {
            return true;
        }

        $user = User::query()->find($userId);

        return self::canUserBeAssigned($user);
    }

    public static function assertUserAssignable(?int $userId, string $fieldName): void
    {
        if ($userId !== null && ! self::isUserIdAssignable($userId)) {
            throw ValidationException::withMessages([
                $fieldName => 'The selected user does not have permission to be assigned a school or a lead.',
            ]);
        }
    }

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly TaskService $tasks,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): CrmSchool
    {
        return DB::transaction(function () use ($data, $actor): CrmSchool {
            $salesOwnerId = ! empty($data['sales_owner_id']) ? (int) $data['sales_owner_id'] : (int) $actor->getKey();
            $implOwnerId = ! empty($data['implementation_owner_id']) ? (int) $data['implementation_owner_id'] : null;

            self::assertUserAssignable($salesOwnerId, 'sales_owner_id');
            self::assertUserAssignable($implOwnerId, 'implementation_owner_id');

            $school = CrmSchool::query()->create([
                ...Arr::only($data, [
                    'code',
                    'name',
                    'lead_id',
                    'project_id',
                    'organizational_unit_id',
                    'school_type_id',
                    'lead_source_id',
                    'contact_name',
                    'contact_email',
                    'contact_phone',
                    'address',
                    'bank_manager_name',
                    'bank_manager_phone',
                    'bank_manager_branch_name',
                    'district_name',
                    'district_manager_name',
                    'district_manager_phone',
                    'total_student_count',
                    'grade_from',
                    'grade_to',
                    'notes',
                ]),
                'number' => $this->numbers->next('school'),
                'sales_owner_id' => $salesOwnerId,
                'implementation_owner_id' => $implOwnerId,
                'onboarding_stage' => $data['onboarding_stage'] ?? 'lead',
                'status' => $data['status'] ?? 'onboarding',
                'stage_entered_at' => now(),
                'kyc_status' => 'not_sent',
                'kyc_token' => Str::random(40),
                'total_student_count' => (int) ($data['total_student_count'] ?? 0),
                'created_by_user_id' => $actor->getKey(),
                'updated_by_user_id' => $actor->getKey(),
            ]);

            $this->syncCrmEntities($school, $actor);

            if (! empty($data['branches']) && is_array($data['branches'])) {
                $this->syncBranches($school, $data['branches']);
            }

            $this->seedDefaultChecklist($school, $actor);
            $this->recalculateStageAndRollups($school);

            $this->audit->record('crm_school.created', $school, null, [
                'number' => $school->number,
                'name' => $school->name,
            ], null, $actor);

            return $school->fresh([
                'organization',
                'primaryContact',
                'customer',
                'branches',
                'checklistItems.assignedTo',
                'checklistItems.task',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CrmSchool $school, array $data, User $actor): CrmSchool
    {
        return DB::transaction(function () use ($school, $data, $actor): CrmSchool {
            if (array_key_exists('sales_owner_id', $data)) {
                self::assertUserAssignable(! empty($data['sales_owner_id']) ? (int) $data['sales_owner_id'] : null, 'sales_owner_id');
            }
            if (array_key_exists('implementation_owner_id', $data)) {
                self::assertUserAssignable(! empty($data['implementation_owner_id']) ? (int) $data['implementation_owner_id'] : null, 'implementation_owner_id');
            }

            $before = $school->only(['name', 'status', 'onboarding_stage', 'sales_owner_id', 'implementation_owner_id']);

            $school->fill(Arr::only($data, [
                'code',
                'name',
                'lead_id',
                'project_id',
                'organizational_unit_id',
                'school_type_id',
                'lead_source_id',
                'contact_name',
                'contact_email',
                'contact_phone',
                'address',
                'bank_manager_name',
                'bank_manager_phone',
                'bank_manager_branch_name',
                'district_name',
                'district_manager_name',
                'district_manager_phone',
                'total_student_count',
                'grade_from',
                'grade_to',
                'sales_owner_id',
                'implementation_owner_id',
                'status',
                'notes',
            ]));
            $school->updated_by_user_id = $actor->getKey();
            $school->save();

            $this->syncCrmEntities($school, $actor);

            if (array_key_exists('branches', $data) && is_array($data['branches'])) {
                $this->syncBranches($school, $data['branches']);
            }

            if ($school->sales_owner_id !== null) {
                $this->markChecklistTitleCompleted($school, 'Sales owner assigned', $actor);
            }

            if ($school->implementation_owner_id !== null) {
                $this->markChecklistTitleCompleted($school, 'Implementation owner assigned', $actor);
            }

            $this->recalculateStageAndRollups($school);

            $this->audit->record('crm_school.updated', $school, $before, [
                'name' => $school->name,
                'status' => $school->status,
                'onboarding_stage' => $school->onboarding_stage,
            ], null, $actor);

            return $school->fresh([
                'organization',
                'primaryContact',
                'customer',
                'branches',
                'checklistItems.assignedTo',
                'checklistItems.task',
            ]);
        });
    }

    public function archive(CrmSchool $school, User $actor): void
    {
        DB::transaction(function () use ($school, $actor): void {
            $school->delete();
            $this->audit->record('crm_school.archived', $school, null, ['number' => $school->number], null, $actor);
        });
    }

    public function syncCrmEntities(CrmSchool $school, User $actor): void
    {
        $ownerId = $school->sales_owner_id ?? $actor->getKey();
        $assigneeId = $school->implementation_owner_id;

        // 1. Sync Organization
        $organization = $school->organization_id
            ? Organization::withTrashed()->find($school->organization_id)
            : null;

        if ($organization === null) {
            $organization = Organization::query()->create([
                'number' => $this->numbers->next('organization'),
                'name' => $school->name,
                'legal_name' => $school->name,
                'email' => $school->contact_email,
                'phone' => $school->contact_phone,
                'address' => $school->address,
                'is_active' => true,
                'notes' => $school->notes,
                'owner_id' => $ownerId,
                'created_by_user_id' => $actor->getKey(),
                'updated_by_user_id' => $actor->getKey(),
            ]);
        } else {
            $organization->fill([
                'name' => $school->name,
                'email' => $school->contact_email ?? $organization->email,
                'phone' => $school->contact_phone ?? $organization->phone,
                'address' => $school->address ?? $organization->address,
                'owner_id' => $ownerId,
                'updated_by_user_id' => $actor->getKey(),
            ])->save();
        }

        // 2. Sync Primary Contact
        $contact = $school->primary_contact_id
            ? Contact::withTrashed()->find($school->primary_contact_id)
            : null;

        if (filled($school->contact_name) || filled($school->contact_email) || filled($school->contact_phone)) {
            [$firstName, $lastName] = $this->splitName((string) ($school->contact_name ?: $school->name));

            if ($contact === null) {
                $contact = Contact::query()->create([
                    'number' => $this->numbers->next('contact'),
                    'organization_id' => $organization->id,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => $school->contact_email,
                    'phone' => $school->contact_phone,
                    'title' => 'School Representative',
                    'is_active' => true,
                    'owner_id' => $ownerId,
                    'assigned_to_id' => $assigneeId,
                    'created_by_user_id' => $actor->getKey(),
                    'updated_by_user_id' => $actor->getKey(),
                ]);
            } else {
                $contact->fill([
                    'organization_id' => $organization->id,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => $school->contact_email ?? $contact->email,
                    'phone' => $school->contact_phone ?? $contact->phone,
                    'owner_id' => $ownerId,
                    'assigned_to_id' => $assigneeId,
                    'updated_by_user_id' => $actor->getKey(),
                ])->save();
            }
        }

        // 3. Sync Customer (customers_identity_xor requires contact_id = null when party_type = 'organization')
        $customer = $school->customer_id
            ? Customer::withTrashed()->find($school->customer_id)
            : Customer::withTrashed()->where('organization_id', $organization->id)->first();

        $customerStatus = $school->status === 'inactive'
            ? CustomerStatus::Inactive
            : CustomerStatus::Active;

        if ($customer === null) {
            $customer = Customer::query()->create([
                'number' => $this->numbers->next('customer'),
                'party_type' => CustomerPartyType::Organization,
                'organization_id' => $organization->id,
                'contact_id' => null,
                'status' => $customerStatus,
                'customer_since' => now()->toDateString(),
                'notes' => $school->notes,
                'owner_id' => $ownerId,
                'assigned_to_id' => $assigneeId,
                'created_by_user_id' => $actor->getKey(),
                'updated_by_user_id' => $actor->getKey(),
            ]);
        } else {
            $customer->fill([
                'party_type' => CustomerPartyType::Organization,
                'organization_id' => $organization->id,
                'contact_id' => null,
                'status' => $customerStatus,
                'owner_id' => $ownerId,
                'assigned_to_id' => $assigneeId,
                'updated_by_user_id' => $actor->getKey(),
            ])->save();
        }

        $school->forceFill([
            'organization_id' => $organization->id,
            'primary_contact_id' => $contact?->id,
            'customer_id' => $customer->id,
        ])->save();
    }

    /**
     * Ensure the 12 default stages and 63 checklist templates exist in the database and return active stages.
     *
     * @return Collection<int, CrmSchoolStage>
     */
    public function ensureStageAndChecklistTemplates(bool $includeInactive = false): Collection
    {
        if (! Schema::hasTable('crm_school_stages') || ! Schema::hasTable('crm_school_checklist_templates')) {
            return collect();
        }

        if (! CrmSchoolStage::query()->exists()) {
            $stages = (array) config('crm_schools.stages', []);

            foreach ($stages as $code => $meta) {
                $stage = CrmSchoolStage::query()->firstOrCreate(
                    ['code' => (string) $code],
                    [
                        'name' => (string) ($meta['label'] ?? $code),
                        'default_due_days' => isset($meta['default_due_days']) ? (int) $meta['default_due_days'] : null,
                        'position' => (int) ($meta['order'] ?? 0),
                        'is_active' => true,
                    ],
                );

                $groupName = isset($meta['group_name']) ? (string) $meta['group_name'] : null;

                foreach (($meta['items'] ?? []) as $idx => $itemDef) {
                    $title = is_array($itemDef) ? (string) ($itemDef['title'] ?? '') : (string) $itemDef;
                    $itemDueDays = is_array($itemDef) && isset($itemDef['default_due_days'])
                        ? (int) $itemDef['default_due_days']
                        : $stage->default_due_days;
                    $itemGroup = is_array($itemDef) && array_key_exists('group_name', $itemDef)
                        ? $itemDef['group_name']
                        : $groupName;

                    if ($title === '') {
                        continue;
                    }

                    CrmSchoolChecklistTemplate::query()->firstOrCreate(
                        [
                            'stage_id' => $stage->id,
                            'title' => $title,
                        ],
                        [
                            'group_name' => $itemGroup,
                            'default_due_days' => $itemDueDays,
                            'default_remind_days' => 1,
                            'position' => $idx + 1,
                            'is_active' => true,
                        ],
                    );
                }
            }
        }

        $query = CrmSchoolStage::query()
            ->with($includeInactive ? 'templates' : 'activeTemplates')
            ->orderBy('position')
            ->orderBy('id');

        if (! $includeInactive) {
            $query->where('is_active', true);
        }

        return $query->get();
    }

    public function seedDefaultChecklist(CrmSchool $school, User $actor): void
    {
        if ($school->checklistItems()->exists()) {
            return;
        }

        $stages = $this->ensureStageAndChecklistTemplates(false);
        $baseDate = $school->created_at ? $school->created_at->copy()->startOfDay() : now()->startOfDay();
        $sort = 0;

        if ($stages->isNotEmpty()) {
            foreach ($stages as $stage) {
                foreach ($stage->activeTemplates as $template) {
                    $sort++;
                    $title = $template->title;
                    $autoDone = $title === 'School registered'
                        || ($title === 'Implementation owner assigned' && $school->implementation_owner_id !== null);
                    $dueDays = $template->default_due_days ?? $stage->default_due_days;

                    CrmSchoolChecklistItem::query()->create([
                        'school_id' => $school->id,
                        'stage_id' => $stage->id,
                        'stage_key' => $stage->code,
                        'template_id' => $template->id,
                        'group_name' => $template->group_name,
                        'title' => $title,
                        'status' => $autoDone ? 'completed' : 'pending',
                        'due_date' => $dueDays !== null ? $baseDate->copy()->addDays((int) $dueDays)->toDateString() : null,
                        'completed_at' => $autoDone ? now() : null,
                        'completed_by_user_id' => $autoDone ? $actor->getKey() : null,
                        'remind_days_before' => $template->default_remind_days ?: 1,
                        'sort_order' => $sort,
                    ]);
                }
            }

            return;
        }

        $fallbackStages = (array) config('crm_schools.stages', []);
        foreach ($fallbackStages as $stageKey => $stageMeta) {
            $groupName = isset($stageMeta['group_name']) ? (string) $stageMeta['group_name'] : null;
            $stageDueDays = isset($stageMeta['default_due_days']) ? (int) $stageMeta['default_due_days'] : null;

            foreach (($stageMeta['items'] ?? []) as $itemDef) {
                $sort++;
                $title = is_array($itemDef) ? (string) ($itemDef['title'] ?? '') : (string) $itemDef;
                $dueDays = is_array($itemDef) && isset($itemDef['default_due_days'])
                    ? (int) $itemDef['default_due_days']
                    : $stageDueDays;
                $autoDone = $title === 'School registered'
                    || ($title === 'Implementation owner assigned' && $school->implementation_owner_id !== null);

                CrmSchoolChecklistItem::query()->create([
                    'school_id' => $school->id,
                    'stage_key' => (string) $stageKey,
                    'group_name' => $groupName,
                    'title' => $title,
                    'status' => $autoDone ? 'completed' : 'pending',
                    'due_date' => $dueDays !== null ? $baseDate->copy()->addDays($dueDays)->toDateString() : null,
                    'completed_at' => $autoDone ? now() : null,
                    'completed_by_user_id' => $autoDone ? $actor->getKey() : null,
                    'remind_days_before' => 1,
                    'sort_order' => $sort,
                ]);
            }
        }
    }

    /**
     * Sync active stage & checklist templates to a single school (adds missing items and cleans up untouched legacy items).
     */
    public function syncTemplatesToSchool(CrmSchool $school, ?User $actor = null): int
    {
        $stages = $this->ensureStageAndChecklistTemplates(false);
        if ($stages->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($school, $stages, $actor): int {
            $legacyObsoleteTitles = [
                'Sales owner assigned',
                'Initial demo & commercial terms agreed',
                'KYC link sent to school',
                'KYC form & branches received',
                'Bank branch & district details verified',
                'School tenant / account provisioned',
                'Academic calendar, branches & grades configured',
                'School admin roles & permissions configured',
                'Student master template shared with school',
                'Student data validated & imported',
                'Student ID codes verified',
                'Tuition & fee structure configured',
                'Installment, discount & fine rules configured',
                'Sample fee bill verified',
                'Bank merchant account & Telebirr credentials configured',
                'End-to-end test payment verified',
                'School admin & bank branch training completed',
                'Production Go-Live sign-off',
                'Handover to Customer Support',
            ];

            // Remove untouched legacy items that were replaced by the 63-item AdeyFee template
            $school->checklistItems()
                ->whereNull('template_id')
                ->whereNull('assigned_to_user_id')
                ->whereNull('task_id')
                ->whereIn('title', $legacyObsoleteTitles)
                ->delete();

            $activeTemplateIds = $stages
                ->flatMap(fn (CrmSchoolStage $s) => $s->activeTemplates->pluck('id'))
                ->all();

            if (! empty($activeTemplateIds)) {
                $school->checklistItems()
                    ->whereNotNull('template_id')
                    ->whereNotIn('template_id', $activeTemplateIds)
                    ->where('status', 'pending')
                    ->whereNull('assigned_to_user_id')
                    ->whereNull('task_id')
                    ->delete();
            }

            $existingItems = $school->checklistItems()->get();
            $baseDate = $school->created_at ? $school->created_at->copy()->startOfDay() : now()->startOfDay();
            $sort = 0;
            $added = 0;

            foreach ($stages as $stage) {
                foreach ($stage->activeTemplates as $template) {
                    $sort++;
                    $dueDays = $template->default_due_days ?? $stage->default_due_days;
                    $defaultDueDate = $dueDays !== null ? $baseDate->copy()->addDays((int) $dueDays)->toDateString() : null;

                    /** @var CrmSchoolChecklistItem|null $match */
                    $match = $existingItems->first(fn (CrmSchoolChecklistItem $i) => (int) $i->template_id === (int) $template->id)
                        ?? $existingItems->first(fn (CrmSchoolChecklistItem $i) => $i->stage_key === $stage->code && strcasecmp(trim($i->title), trim($template->title)) === 0);

                    if ($match !== null) {
                        $match->forceFill([
                            'stage_id' => $stage->id,
                            'stage_key' => $stage->code,
                            'template_id' => $template->id,
                            'group_name' => $match->group_name ?: $template->group_name,
                            'due_date' => $match->due_date?->toDateString() ?? $defaultDueDate,
                            'sort_order' => $sort,
                        ])->save();
                    } else {
                        $autoDone = $template->title === 'School registered'
                            || ($template->title === 'Implementation owner assigned' && $school->implementation_owner_id !== null);

                        CrmSchoolChecklistItem::query()->create([
                            'school_id' => $school->id,
                            'stage_id' => $stage->id,
                            'stage_key' => $stage->code,
                            'template_id' => $template->id,
                            'group_name' => $template->group_name,
                            'title' => $template->title,
                            'status' => $autoDone ? 'completed' : 'pending',
                            'due_date' => $defaultDueDate,
                            'completed_at' => $autoDone ? now() : null,
                            'completed_by_user_id' => $autoDone ? $actor?->getKey() : null,
                            'remind_days_before' => $template->default_remind_days ?: 1,
                            'sort_order' => $sort,
                        ]);
                        $added++;
                    }
                }
            }

            $this->recalculateStageAndRollups($school);

            return $added;
        });
    }

    public function syncTemplatesToAllSchools(?User $actor = null): int
    {
        $totalAdded = 0;

        foreach (CrmSchool::query()->get() as $school) {
            $totalAdded += $this->syncTemplatesToSchool($school, $actor);
        }

        return $totalAdded;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveChecklistItem(CrmSchool $school, ?CrmSchoolChecklistItem $item, array $data, User $actor): CrmSchoolChecklistItem
    {
        return DB::transaction(function () use ($school, $item, $data, $actor): CrmSchoolChecklistItem {
            if (array_key_exists('assigned_to_user_id', $data)) {
                self::assertUserAssignable(! empty($data['assigned_to_user_id']) ? (int) $data['assigned_to_user_id'] : null, 'assigned_to_user_id');
            }

            $isNew = $item === null;

            if ($item !== null && $item->exists && $item->status === 'completed') {
                throw ValidationException::withMessages([
                    'status' => 'Completed checklist tasks cannot be edited or undone.',
                ]);
            }

            if ($item !== null && $item->exists && array_key_exists('due_date', $data)) {
                $incomingDueDate = $data['due_date'] ? (string) $data['due_date'] : null;
                $existingDueDate = $item->due_date?->toDateString();

                if ($incomingDueDate !== $existingDueDate) {
                    throw ValidationException::withMessages([
                        'due_date' => 'Checklist task due dates cannot be edited.',
                    ]);
                }
            }

            $item ??= new CrmSchoolChecklistItem([
                'school_id' => $school->id,
                'status' => 'pending',
                'remind_days_before' => 1,
                'sort_order' => ((int) $school->checklistItems()->max('sort_order')) + 1,
            ]);

            $previousStatus = $item->exists ? $item->status : null;
            $status = $data['status'] ?? $item->status ?? 'pending';
            $wasCompleted = $item->isCompleted();
            $nowCompleted = in_array($status, ['completed', 'skipped'], true);
            $statusChanged = ! $isNew && $previousStatus !== $status;

            $stageKey = (string) ($data['stage_key'] ?? $item->stage_key ?? $school->onboarding_stage);
            $stageId = $item->stage_id;
            if (Schema::hasTable('crm_school_stages')) {
                $stageId = CrmSchoolStage::query()->where('code', $stageKey)->value('id') ?? $stageId;
            }

            $item->fill([
                'stage_id' => $stageId,
                'stage_key' => $stageKey,
                'group_name' => array_key_exists('group_name', $data) ? $data['group_name'] : $item->group_name,
                'title' => $data['title'] ?? $item->title,
                'description' => array_key_exists('description', $data) ? $data['description'] : $item->description,
                'status' => $status,
                'assigned_to_user_id' => array_key_exists('assigned_to_user_id', $data)
                    ? ($data['assigned_to_user_id'] ?: null)
                    : $item->assigned_to_user_id,
                'due_date' => $isNew && array_key_exists('due_date', $data)
                    ? ($data['due_date'] ?: null)
                    : $item->due_date?->toDateString(),
                'remind_days_before' => (int) ($data['remind_days_before'] ?? $item->remind_days_before ?? 1),
                'completed_at' => $nowCompleted ? (($wasCompleted && ! $statusChanged) ? ($item->completed_at ?? now()) : now()) : null,
                'completed_by_user_id' => $nowCompleted ? (($wasCompleted && ! $statusChanged) ? ($item->completed_by_user_id ?? $actor->getKey()) : $actor->getKey()) : null,
            ]);
            $item->save();

            $this->syncChecklistItemTask($item, $actor);
            $this->recalculateStageAndRollups($school);

            $auditPayload = [
                'item_id' => $item->id,
                'title' => $item->title,
                'status' => $item->status,
            ];

            if ($item->status === 'skipped') {
                $auditPayload['skipped_at'] = $item->completed_at?->toIso8601String();
                $auditPayload['skipped_by_user_id'] = $item->completed_by_user_id;
                $auditPayload['skipped_by'] = $actor->name;
            } elseif ($item->status === 'completed') {
                $auditPayload['completed_at'] = $item->completed_at?->toIso8601String();
                $auditPayload['completed_by_user_id'] = $item->completed_by_user_id;
                $auditPayload['completed_by'] = $actor->name;
            }

            $this->audit->record(
                $isNew ? 'crm_school.checklist_item_added' : 'crm_school.checklist_item_updated',
                $school,
                null,
                $auditPayload,
                null,
                $actor,
            );

            return $item->fresh(['assignedTo', 'completedBy', 'task']);
        });
    }

    public function toggleChecklistItem(CrmSchool $school, CrmSchoolChecklistItem $item, User $actor): CrmSchoolChecklistItem
    {
        if ($item->status === 'completed') {
            throw ValidationException::withMessages([
                'status' => 'Completed checklist tasks cannot be undone.',
            ]);
        }

        return $this->saveChecklistItem($school, $item, ['status' => 'completed'], $actor);
    }

    public function syncChecklistItemTask(CrmSchoolChecklistItem $item, User $actor): void
    {
        $school = $item->relationLoaded('school') ? $item->school : CrmSchool::query()->findOrFail($item->school_id);
        $task = $item->task_id !== null ? Task::query()->find($item->task_id) : null;

        if ($item->assigned_to_user_id !== null && $task === null) {
            $unitId = $this->resolveUnitIdForTask($school, (int) $item->assigned_to_user_id, $actor);
            $dueDate = $item->due_date?->toDateString() ?? now()->addDays(7)->toDateString();

            if ($school->project_id !== null || $unitId !== null) {
                $task = $this->tasks->create([
                    'title' => "[{$school->name}] {$item->title}",
                    'description' => $item->description ?: "School onboarding checklist task ({$school->stageLabel()}) for {$school->name}.",
                    'project_id' => $school->project_id,
                    'organizational_unit_id' => $school->project_id ? null : $unitId,
                    'owner_user_id' => $school->implementation_owner_id ?? $school->sales_owner_id ?? $actor->getKey(),
                    'assignee_user_id' => $item->assigned_to_user_id,
                    'priority' => 'medium',
                    'start_date' => now()->toDateString(),
                    'due_date' => $dueDate,
                ], $actor);

                $item->forceFill(['task_id' => $task->id])->save();
            }
        } elseif ($task !== null && ! $task->isClosed() && $item->assigned_to_user_id !== null && (int) $task->assignee_user_id !== (int) $item->assigned_to_user_id) {
            try {
                $this->tasks->update($task, [
                    'title' => "[{$school->name}] {$item->title}",
                    'assignee_user_id' => $item->assigned_to_user_id,
                ], $actor);
            } catch (Throwable) {
                $task->forceFill([
                    'title' => "[{$school->name}] {$item->title}",
                    'assignee_user_id' => $item->assigned_to_user_id,
                ])->save();
            }
        }

        if ($task !== null) {
            $completedStatus = (string) config('tasks.statuses.completed', 'completed');

            if ($item->status === 'completed' && $task->status !== $completedStatus) {
                try {
                    $this->tasks->changeStatus($task, $completedStatus, 'Completed from School Onboarding checklist', $actor);
                } catch (Throwable) {
                    $from = $task->status;
                    $task->forceFill([
                        'status' => $completedStatus,
                        'completed_at' => now(),
                    ])->save();

                    TaskStatusHistory::query()->create([
                        'task_id' => $task->id,
                        'from_status' => $from,
                        'to_status' => $completedStatus,
                        'reason' => 'Completed from School Onboarding checklist',
                        'changed_by' => $actor->getKey(),
                    ]);
                }
            } elseif ($item->status === 'pending' && $task->status === $completedStatus) {
                try {
                    $this->tasks->changeStatus($task, 'in_progress', 'Reopened from School Onboarding checklist', $actor);
                } catch (Throwable) {
                    $task->forceFill([
                        'status' => 'in_progress',
                        'completed_at' => null,
                    ])->save();
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $branches
     */
    public function syncBranches(CrmSchool $school, array $branches): void
    {
        $school->branches()->delete();

        foreach (array_values($branches) as $index => $row) {
            $name = trim((string) ($row['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            CrmSchoolBranch::query()->create([
                'school_id' => $school->id,
                'name' => $name,
                'address' => $row['address'] ?? null,
                'contact_name' => $row['contact_name'] ?? null,
                'contact_phone' => $row['contact_phone'] ?? null,
                'student_count' => max(0, (int) ($row['student_count'] ?? 0)),
                'grade_from' => $row['grade_from'] ?? null,
                'grade_to' => $row['grade_to'] ?? null,
                'is_main' => (bool) ($row['is_main'] ?? ($index === 0)),
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveBranch(CrmSchool $school, ?CrmSchoolBranch $branch, array $data, User $actor): CrmSchoolBranch
    {
        return DB::transaction(function () use ($school, $branch, $data, $actor): CrmSchoolBranch {
            $branch ??= new CrmSchoolBranch([
                'school_id' => $school->id,
                'sort_order' => ((int) $school->branches()->max('sort_order')) + 1,
            ]);

            $branch->fill([
                'name' => trim((string) $data['name']),
                'address' => $data['address'] ?? null,
                'contact_name' => $data['contact_name'] ?? null,
                'contact_phone' => $data['contact_phone'] ?? null,
                'student_count' => max(0, (int) ($data['student_count'] ?? 0)),
                'grade_from' => $data['grade_from'] ?? null,
                'grade_to' => $data['grade_to'] ?? null,
                'is_main' => (bool) ($data['is_main'] ?? $branch->is_main ?? false),
            ]);
            $branch->save();

            $this->recalculateStageAndRollups($school);

            $this->audit->record('crm_school.branch_saved', $school, null, ['branch_id' => $branch->id, 'name' => $branch->name], null, $actor);

            return $branch;
        });
    }

    public function deleteBranch(CrmSchool $school, CrmSchoolBranch $branch, User $actor): void
    {
        DB::transaction(function () use ($school, $branch, $actor): void {
            $name = $branch->name;
            $branch->delete();
            $this->recalculateStageAndRollups($school);
            $this->audit->record('crm_school.branch_deleted', $school, ['name' => $name], null, null, $actor);
        });
    }

    public function sendKyc(CrmSchool $school, User $actor): CrmSchool
    {
        return DB::transaction(function () use ($school, $actor): CrmSchool {
            $school->forceFill([
                'kyc_status' => 'sent',
                'kyc_sent_at' => now(),
                'updated_by_user_id' => $actor->getKey(),
            ])->save();

            $this->markChecklistTitleCompleted($school, 'KYC link sent to school', $actor);
            $this->recalculateStageAndRollups($school);

            if ($school->customer_id !== null && Schema::hasTable('activities')) {
                Activity::query()->create([
                    'number' => $this->numbers->next('activity'),
                    'type' => ActivityType::FollowUp,
                    'status' => ActivityStatus::Completed,
                    'subject' => 'KYC Onboarding Requested from '.$school->name,
                    'body' => 'Marked school KYC & branch requirements as requested from school contact.',
                    'related_type' => CrmEntityType::Customer,
                    'related_id' => $school->customer_id,
                    'owner_id' => $actor->getKey(),
                    'performed_by_user_id' => $actor->getKey(),
                    'completed_at' => now(),
                ]);
            }

            $this->audit->record('crm_school.kyc_sent', $school, null, ['kyc_status' => 'sent'], null, $actor);

            return $school->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submitKyc(CrmSchool $school, array $payload, ?User $actor = null): CrmSchool
    {
        return DB::transaction(function () use ($school, $payload, $actor): CrmSchool {
            $school->fill(Arr::only($payload, [
                'contact_name',
                'contact_email',
                'contact_phone',
                'address',
                'bank_manager_name',
                'bank_manager_phone',
                'bank_manager_branch_name',
                'district_name',
                'district_manager_name',
                'district_manager_phone',
                'total_student_count',
                'grade_from',
                'grade_to',
                'kyc_notes',
            ]));

            $school->kyc_status = 'received';
            $school->kyc_received_at = now();
            $school->save();

            if (! empty($payload['branches']) && is_array($payload['branches'])) {
                $this->syncBranches($school, $payload['branches']);
            }

            $this->markChecklistTitleCompleted($school, 'KYC link sent to school', $actor);
            $this->markChecklistTitleCompleted($school, 'KYC form & branches received', $actor);
            $this->markChecklistTitleCompleted($school, 'School KYC documents received', $actor);
            $this->recalculateStageAndRollups($school);

            if ($actor !== null) {
                $this->syncCrmEntities($school, $actor);
            }

            $this->audit->record('crm_school.kyc_received', $school, null, [
                'kyc_status' => 'received',
                'branches_count' => $school->branches()->count(),
                'total_student_count' => $school->total_student_count,
            ], null, $actor);

            return $school->fresh(['branches', 'checklistItems']);
        });
    }

    public function verifyKyc(CrmSchool $school, ?string $notes, User $actor): CrmSchool
    {
        return DB::transaction(function () use ($school, $notes, $actor): CrmSchool {
            $school->forceFill([
                'kyc_status' => 'verified',
                'kyc_verified_at' => now(),
                'kyc_verified_by' => $actor->getKey(),
                'kyc_notes' => $notes ?? $school->kyc_notes,
                'updated_by_user_id' => $actor->getKey(),
            ])->save();

            $this->markChecklistTitleCompleted($school, 'KYC link sent to school', $actor);
            $this->markChecklistTitleCompleted($school, 'KYC form & branches received', $actor);
            $this->markChecklistTitleCompleted($school, 'Bank branch & district details verified', $actor);
            $this->markChecklistTitleCompleted($school, 'School KYC documents received', $actor);
            $this->markChecklistTitleCompleted($school, 'School verification completed', $actor);
            $this->markChecklistTitleCompleted($school, 'Merchant/payment KYC completed', $actor);
            $this->markChecklistTitleCompleted($school, 'Bank account verified', $actor);
            $this->markChecklistTitleCompleted($school, 'Authorized signatory verified', $actor);
            $this->recalculateStageAndRollups($school);

            $this->audit->record('crm_school.kyc_verified', $school, null, ['kyc_status' => 'verified'], $notes, $actor);

            return $school->fresh(['branches', 'checklistItems']);
        });
    }

    public function recalculateStageAndRollups(CrmSchool $school): CrmSchool
    {
        $branchCount = $school->branches()->count();

        if ($branchCount > 0) {
            $branchStudents = (int) $school->branches()->sum('student_count');

            if ($branchStudents > 0) {
                $school->total_student_count = $branchStudents;
            }
        }

        $items = $school->checklistItems()->get();
        $stages = Schema::hasTable('crm_school_stages')
            ? CrmSchoolStage::query()->active()->pluck('code')->all()
            : [];
        if ($stages === []) {
            $stages = array_keys((array) config('crm_schools.stages', []));
        }

        if ($items->isNotEmpty() && $stages !== []) {
            $resolvedStage = 'go_live';
            $allDone = true;

            foreach ($stages as $stageKey) {
                // KYC & Verification does not block moving to the next stage
                if ($stageKey === 'kyc_verification') {
                    continue;
                }

                $stageItems = $items->where('stage_key', $stageKey);

                if ($stageItems->isEmpty()) {
                    continue;
                }

                $openInStage = $stageItems->reject(fn (CrmSchoolChecklistItem $item) => $item->isCompleted());

                if ($openInStage->isNotEmpty()) {
                    $resolvedStage = $stageKey;
                    $allDone = false;
                    break;
                }
            }

            if ($school->onboarding_stage !== $resolvedStage) {
                $school->onboarding_stage = $resolvedStage;
                $school->stage_entered_at = now();
            }

            if ($allDone) {
                $school->onboarding_stage = 'go_live';
                $school->status = 'active';
                $school->go_live_at ??= now();

                if ($school->customer_id !== null) {
                    Customer::query()->whereKey($school->customer_id)->update([
                        'status' => CustomerStatus::Active->value,
                    ]);
                }
            }
        }

        $school->save();

        return $school;
    }

    /**
     * Ensure the 14 default school KYC & merchant onboarding document requirements exist in `lookups`.
     *
     * @return Collection<int, Lookup>
     */
    public function ensureSchoolDocumentCategories(bool $includeInactive = false): Collection
    {
        $existing = Lookup::query()
            ->where('type', 'school_document_types')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        if ($existing->isEmpty()) {
            $defaults = (array) config('crm_schools.required_documents', []);

            foreach ($defaults as $idx => $doc) {
                Lookup::query()->firstOrCreate(
                    [
                        'type' => 'school_document_types',
                        'code' => (string) ($doc['code'] ?? Str::slug((string) ($doc['name'] ?? 'doc_'.$idx), '_')),
                    ],
                    [
                        'name' => (string) ($doc['name'] ?? 'Required Document'),
                        'color' => 'blue',
                        'position' => $idx + 1,
                        'is_active' => true,
                    ],
                );
            }

            $existing = Lookup::query()
                ->where('type', 'school_document_types')
                ->orderBy('position')
                ->orderBy('id')
                ->get();
        }

        return $includeInactive
            ? $existing->values()
            : $existing->where('is_active', true)->values();
    }

    /**
     * Build the required document checklist for a school, matched against its CustomerDocument records.
     *
     * @return list<array<string, mixed>>
     */
    public function documentChecklistFor(CrmSchool $school, bool $includeInactive = true): array
    {
        $categories = $this->ensureSchoolDocumentCategories($includeInactive);

        $documentsByCategoryId = $school->customer_id === null
            ? collect()
            : CustomerDocument::query()
                ->where('customer_id', $school->customer_id)
                ->whereIn('document_category_id', $categories->pluck('id'))
                ->with('uploader:id,name')
                ->latest('id')
                ->get()
                ->keyBy('document_category_id');

        return $categories->map(function (Lookup $category) use ($documentsByCategoryId, $school): array {
            /** @var CustomerDocument|null $doc */
            $doc = $documentsByCategoryId->get($category->id);

            return [
                'category_id' => $category->id,
                'code' => $category->code,
                'name' => $category->name,
                'position' => $category->position,
                'is_active' => (bool) $category->is_active,
                'is_received' => $doc !== null,
                'status_label' => $doc !== null ? 'Received' : 'Not yet received.',
                'document' => $doc ? [
                    'id' => $doc->id,
                    'original_filename' => $doc->original_filename,
                    'mime_type' => $doc->mime_type,
                    'size_bytes' => (int) $doc->size_bytes,
                    'uploaded_by' => $doc->uploader?->name,
                    'uploaded_at' => $doc->created_at?->toDateTimeString(),
                    'download_url' => route('crm.schools.documents.download', [
                        'school' => $school->id,
                        'document' => $doc->id,
                    ]),
                ] : null,
            ];
        })->all();
    }

    public function uploadDocument(
        CrmSchool $school,
        int $categoryId,
        UploadedFile $file,
        ?User $actor = null,
    ): CustomerDocument {
        return DB::transaction(function () use ($school, $categoryId, $file, $actor): CustomerDocument {
            if ($school->customer_id === null) {
                $fallbackActor = $actor
                    ?? ($school->sales_owner_id ? User::query()->find($school->sales_owner_id) : null)
                    ?? User::query()->firstOrFail();
                $this->syncCrmEntities($school, $fallbackActor);
                $school->refresh();
            }

            $uploaderId = $actor?->getKey()
                ?? $school->sales_owner_id
                ?? $school->implementation_owner_id
                ?? $school->created_by_user_id
                ?? User::query()->value('id');

            // Replace any previous active document uploaded for this same requirement slot
            CustomerDocument::query()
                ->where('customer_id', $school->customer_id)
                ->where('document_category_id', $categoryId)
                ->delete();

            $path = $file->store("crm/documents/{$school->customer_id}/school-kyc", 'local');
            $realPath = $file->getRealPath();
            $checksum = $realPath ? hash_file('sha256', $realPath) : null;

            $document = CustomerDocument::query()->create([
                'customer_id' => $school->customer_id,
                'document_category_id' => $categoryId,
                'original_filename' => $file->getClientOriginalName(),
                'disk' => 'local',
                'path' => $path,
                'mime_type' => $file->getClientMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'checksum' => $checksum,
                'uploaded_by' => $uploaderId,
            ]);

            $this->audit->record('crm.customer_document_uploaded', $school, null, [
                'document_id' => $document->id,
                'document_category_id' => $categoryId,
                'filename' => $document->original_filename,
            ], null, $actor);

            return $document;
        });
    }

    public function deleteDocument(CrmSchool $school, CustomerDocument $document, User $actor): void
    {
        DB::transaction(function () use ($school, $document, $actor): void {
            $filename = $document->original_filename;
            $categoryId = $document->document_category_id;
            $document->delete();

            $this->audit->record('crm_school.updated', $school, [
                'deleted_document' => $filename,
                'document_category_id' => $categoryId,
            ], null, 'Removed school KYC document', $actor);
        });
    }

    private function markChecklistTitleCompleted(CrmSchool $school, string $title, ?User $actor = null): void
    {
        $item = $school->checklistItems()
            ->where('title', $title)
            ->first();

        if ($item !== null && ! $item->isCompleted()) {
            $item->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'completed_by_user_id' => $actor?->getKey(),
            ])->save();
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $trimmed = trim($name);

        if ($trimmed === '') {
            return ['School', 'Contact'];
        }

        $parts = preg_split('/\s+/', $trimmed, 2) ?: [$trimmed];

        return [$parts[0], $parts[1] ?? 'Admin'];
    }

    private function resolveUnitIdForTask(CrmSchool $school, int $assigneeUserId, User $actor): ?int
    {
        if ($school->organizational_unit_id !== null) {
            return (int) $school->organizational_unit_id;
        }

        $assigneeUnit = EmployeeProfile::query()
            ->where('user_id', $assigneeUserId)
            ->whereNotNull('organizational_unit_id')
            ->value('organizational_unit_id');

        if ($assigneeUnit !== null) {
            return (int) $assigneeUnit;
        }

        $actorUnit = EmployeeProfile::query()
            ->where('user_id', $actor->getKey())
            ->whereNotNull('organizational_unit_id')
            ->value('organizational_unit_id');

        if ($actorUnit !== null) {
            return (int) $actorUnit;
        }

        $operating = OrganizationalUnit::query()->operating()->value('id')
            ?? OrganizationalUnit::query()->value('id');

        return $operating === null ? null : (int) $operating;
    }
}

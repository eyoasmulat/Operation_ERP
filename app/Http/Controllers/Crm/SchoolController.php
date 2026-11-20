<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\CrmSchool;
use App\Models\CrmSchoolBranch;
use App\Models\CrmSchoolChecklistItem;
use App\Models\CustomerDocument;
use App\Models\LeadSource;
use App\Models\Lookup;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Crm\SchoolOnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SchoolController extends Controller
{
    public function __construct(
        private readonly SchoolOnboardingService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CrmSchool::class);

        $user = $request->user();
        $schools = CrmSchool::query()
            ->accessibleBy($user, 'crm_customers.view')
            ->with('checklistItems:id,school_id,status,due_date,stage_key')
            ->get(['id', 'status', 'onboarding_stage', 'kyc_status', 'total_student_count']);

        $total = $schools->count();
        $onboardingCount = $schools->where('status', 'onboarding')->count();
        $kycReceivedCount = $schools->where('kyc_status', 'received')->count();
        $overdueCount = $schools->filter(fn (CrmSchool $s) => $s->isOverdue())->count();

        return Inertia::render('crm/schools/index', [
            'filters' => [
                'onboarding_stage' => (string) $request->query('onboarding_stage', ''),
                'kyc_status' => (string) $request->query('kyc_status', ''),
                'school_type_id' => (string) $request->query('school_type_id', ''),
                'sales_owner_id' => (string) $request->query('sales_owner_id', ''),
                'implementation_owner_id' => (string) $request->query('implementation_owner_id', ''),
                'overdue_only' => (string) $request->query('overdue_only', ''),
            ],
            'stats' => [
                ['label' => 'Total Schools', 'value' => $total],
                ['label' => 'Onboarding', 'value' => $onboardingCount],
                ['label' => 'KYC Received', 'value' => $kycReceivedCount],
                ['label' => 'Overdue Stages', 'value' => $overdueCount],
            ],
            'stages' => $this->stageOptions(),
            'kycStatuses' => $this->kycStatusOptions(),
            'schoolTypes' => Lookup::optionsFor('school_types'),
            'leadSources' => LeadSource::query()->where('is_active', true)->orderBy('position')->get(['id', 'name']),
            'users' => SchoolOnboardingService::assignableUsersQuery()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', CrmSchool::class);

        return Inertia::render('crm/schools/form', [
            'mode' => 'create',
            'school' => null,
            ...$this->formLookups($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CrmSchool::class);

        $data = $this->validateSchool($request);
        $school = $this->service->create($data, $request->user());

        return redirect()->route('crm.schools.show', $school)->with('success', 'School created and onboarding checklist initialized.');
    }

    public function show(Request $request, CrmSchool $school, string $section = 'overview'): Response
    {
        $this->authorize('view', $school);
        abort_unless(in_array($section, ['overview', 'checklist', 'branches', 'documents', 'tickets', 'activities'], true), 404);

        // Automatically sync dynamic 12-stage checklist templates if this school was created with the legacy non-templated checklist
        if ($school->checklistItems()->whereNotNull('template_id')->doesntExist()) {
            $this->service->syncTemplatesToSchool($school, $request->user());
            $school->refresh();
        }

        $school->load([
            'organization',
            'primaryContact',
            'customer',
            'schoolType:id,name,color',
            'leadSource:id,name',
            'salesOwner:id,name,email',
            'implementationOwner:id,name,email',
            'kycVerifier:id,name',
            'organizationalUnit:id,name,code',
            'project:id,name,project_number',
            'branches',
            'checklistItems.assignedTo:id,name',
            'checklistItems.completedBy:id,name',
            'checklistItems.task:id,task_number,title,status,due_date',
        ]);

        $tickets = $school->customer_id === null
            ? collect()
            : Ticket::query()
                ->where('customer_id', $school->customer_id)
                ->with(['crmMeta.contact:id,first_name,last_name', 'owner:id,name', 'type:id,name,code'])
                ->latest('id')
                ->get()
                ->map(fn (Ticket $t): array => [
                    'id' => $t->id,
                    'ticket_number' => $t->ticket_number,
                    'title' => $t->title,
                    'status' => $t->status,
                    'priority' => $t->priority,
                    'severity' => $t->severity,
                    'target_resolution_on' => $t->target_resolution_on?->toDateString(),
                    'owner' => $t->owner?->name,
                    'type' => $t->type?->name,
                    'channel' => $t->crmMeta?->channel,
                    'is_sla_breached' => (bool) ($t->crmMeta?->is_sla_breached ?? false),
                    'created_at' => $t->created_at?->toDateString(),
                ]);

        $orgId = $school->organization_id;
        $custId = $school->customer_id;

        $activities = Activity::query()
            ->where(function ($q) use ($orgId, $custId) {
                $matched = false;
                if ($custId) {
                    $q->where(fn ($sub) => $sub->where('related_type', CrmEntityType::Customer)->where('related_id', $custId));
                    $matched = true;
                }
                if ($orgId) {
                    if ($matched) {
                        $q->orWhere(fn ($sub) => $sub->where('related_type', CrmEntityType::Organization)->where('related_id', $orgId));
                    } else {
                        $q->where(fn ($sub) => $sub->where('related_type', CrmEntityType::Organization)->where('related_id', $orgId));
                        $matched = true;
                    }
                }
                if ($matched) {
                    $q->orWhereHas('links', function ($lq) use ($orgId, $custId) {
                        $lq->where(function ($matchLink) use ($orgId, $custId) {
                            if ($custId) {
                                $matchLink->where('customer_id', $custId);
                            }
                            if ($orgId) {
                                if ($custId) {
                                    $matchLink->orWhere('organization_id', $orgId);
                                } else {
                                    $matchLink->where('organization_id', $orgId);
                                }
                            }
                        });
                    })->orWhereHas('hostMeeting', function ($mq) use ($orgId, $custId) {
                        $mq->where(function ($matchMeeting) use ($orgId, $custId) {
                            if ($custId) {
                                $matchMeeting->where('customer_id', $custId);
                            }
                            if ($orgId) {
                                if ($custId) {
                                    $matchMeeting->orWhere('organization_id', $orgId);
                                } else {
                                    $matchMeeting->where('organization_id', $orgId);
                                }
                            }
                        });
                    });
                } else {
                    $q->whereRaw('0 = 1');
                }
            })
            ->with(['owner:id,name', 'assignedTo:id,name', 'hostMeeting.attachments'])
            ->latest('id')
            ->get()
            ->map(fn (Activity $a): array => [
                'id' => $a->id,
                'number' => $a->number,
                'type' => $a->type instanceof \BackedEnum ? $a->type->value : (string) $a->type,
                'status' => $a->status instanceof \BackedEnum ? $a->status->value : (string) $a->status,
                'subject' => $a->subject,
                'body' => $a->body,
                'due_at' => $a->due_at?->toIso8601String(),
                'starts_at' => $a->starts_at?->toIso8601String(),
                'ends_at' => $a->ends_at?->toIso8601String(),
                'duration_minutes' => $a->duration_minutes,
                'meeting_mode' => $a->meeting_mode,
                'meeting_url' => $a->meeting_url,
                'location' => $a->location,
                'cancellation_reason' => $a->cancellation_reason,
                'cancelled_at' => $a->cancelled_at?->toIso8601String(),
                'completed_at' => $a->completed_at?->toIso8601String(),
                'owner' => $a->owner?->name,
                'assigned_to' => $a->assignedTo?->name,
                'host_meeting' => $a->hostMeeting ? [
                    'id' => $a->hostMeeting->id,
                    'meeting_number' => $a->hostMeeting->meeting_number,
                    'title' => $a->hostMeeting->title,
                    'status' => $a->hostMeeting->status,
                    'attachments_count' => $a->hostMeeting->attachments->count(),
                    'attachments' => $a->hostMeeting->attachments->map(fn ($att) => [
                        'id' => $att->id,
                        'title' => $att->title,
                        'original_name' => $att->original_name,
                        'size' => $att->size,
                    ])->values()->all(),
                ] : null,
            ]);

        $dynamicStages = $this->service->ensureStageAndChecklistTemplates(false);
        $stageMap = $dynamicStages->isNotEmpty()
            ? $dynamicStages->mapWithKeys(fn ($s) => [$s->code => ['label' => $s->name, 'order' => $s->position]])->all()
            : collect((array) config('crm_schools.stages', []))->mapWithKeys(fn ($m, $k) => [$k => ['label' => (string) ($m['label'] ?? $k), 'order' => (int) ($m['order'] ?? 0)]])->all();

        $groupedChecklist = [];

        foreach ($stageMap as $stageKey => $meta) {
            $stageItems = $school->checklistItems
                ->where('stage_key', $stageKey)
                ->values()
                ->map(fn (CrmSchoolChecklistItem $item): array => [
                    'id' => $item->id,
                    'stage_key' => $item->stage_key,
                    'group_name' => $item->group_name,
                    'title' => $item->title,
                    'description' => $item->description,
                    'status' => $item->status,
                    'is_completed' => $item->isCompleted(),
                    'is_overdue' => $item->isOverdue(),
                    'assigned_to_user_id' => $item->assigned_to_user_id,
                    'assigned_to' => $item->assignedTo ? ['id' => $item->assignedTo->id, 'name' => $item->assignedTo->name] : null,
                    'due_date' => $item->due_date?->toDateString(),
                    'due_date_formatted' => $item->due_date?->format('M j, Y'),
                    'remind_days_before' => $item->remind_days_before,
                    'completed_at' => $item->completed_at?->toIso8601String(),
                    'completed_at_formatted' => $item->completed_at?->format('M j, Y g:i A'),
                    'completed_by' => $item->completedBy?->name,
                    'skipped_at' => $item->status === 'skipped' ? $item->completed_at?->toIso8601String() : null,
                    'skipped_at_formatted' => $item->status === 'skipped' ? $item->completed_at?->format('M j, Y g:i A') : null,
                    'skipped_by' => $item->status === 'skipped' ? $item->completedBy?->name : null,
                    'task_id' => $item->task_id,
                    'task' => $item->task ? [
                        'id' => $item->task->id,
                        'task_number' => $item->task->task_number,
                        'title' => $item->task->title,
                        'status' => $item->task->status,
                    ] : null,
                ])
                ->all();

            $doneCount = collect($stageItems)->where('is_completed', true)->count();
            $totalCount = count($stageItems);

            $groupedChecklist[] = [
                'key' => (string) $stageKey,
                'label' => (string) ($meta['label'] ?? $stageKey),
                'order' => (int) ($meta['order'] ?? 0),
                'total' => $totalCount,
                'completed' => $doneCount,
                'is_current' => $school->onboarding_stage === $stageKey,
                'is_done' => $totalCount > 0 && $doneCount === $totalCount,
                'has_overdue' => collect($stageItems)->where('is_overdue', true)->isNotEmpty(),
                'items' => $stageItems,
            ];
        }

        return Inertia::render('crm/schools/show', [
            'school' => [
                'id' => $school->id,
                'number' => $school->number,
                'code' => $school->code,
                'name' => $school->name,
                'status' => $school->status,
                'onboarding_stage' => $school->onboarding_stage,
                'stage_label' => $school->stageLabel(),
                'overdue_stage_label' => $school->overdueStageLabel(),
                'progress_percent' => $school->progressPercent(),
                'kyc_status' => $school->kyc_status,
                'kyc_sent_at' => $school->kyc_sent_at?->toIso8601String(),
                'kyc_received_at' => $school->kyc_received_at?->toIso8601String(),
                'kyc_verified_at' => $school->kyc_verified_at?->toIso8601String(),
                'kyc_verifier' => $school->kycVerifier?->name,
                'kyc_notes' => $school->kyc_notes,
                'contact_name' => $school->contact_name,
                'contact_email' => $school->contact_email,
                'contact_phone' => $school->contact_phone,
                'address' => $school->address,
                'bank_manager_name' => $school->bank_manager_name,
                'bank_manager_phone' => $school->bank_manager_phone,
                'bank_manager_branch_name' => $school->bank_manager_branch_name,
                'district_name' => $school->district_name,
                'district_manager_name' => $school->district_manager_name,
                'district_manager_phone' => $school->district_manager_phone,
                'total_student_count' => $school->total_student_count,
                'grade_from' => $school->grade_from,
                'grade_to' => $school->grade_to,
                'notes' => $school->notes,
                'school_type' => $school->schoolType ? ['id' => $school->schoolType->id, 'name' => $school->schoolType->name] : null,
                'lead_source' => $school->leadSource ? ['id' => $school->leadSource->id, 'name' => $school->leadSource->name] : null,
                'sales_owner' => $school->salesOwner ? ['id' => $school->salesOwner->id, 'name' => $school->salesOwner->name] : null,
                'implementation_owner' => $school->implementationOwner ? ['id' => $school->implementationOwner->id, 'name' => $school->implementationOwner->name] : null,
                'organization' => $school->organization ? ['id' => $school->organization->id, 'number' => $school->organization->number, 'name' => $school->organization->name] : null,
                'primary_contact' => $school->primaryContact ? ['id' => $school->primaryContact->id, 'number' => $school->primaryContact->number, 'name' => $school->primaryContact->fullName()] : null,
                'customer' => $school->customer ? ['id' => $school->customer->id, 'number' => $school->customer->number] : null,
                'organizational_unit' => $school->organizationalUnit ? ['id' => $school->organizationalUnit->id, 'name' => $school->organizationalUnit->name] : null,
                'project' => $school->project ? ['id' => $school->project->id, 'project_number' => $school->project->project_number, 'name' => $school->project->name] : null,
                'branches' => $school->branches,
            ],
            'section' => $section,
            'checklistStages' => $groupedChecklist,
            'requiredDocuments' => $this->service->documentChecklistFor($school),
            'tickets' => $tickets,
            'ticketTypes' => TicketType::query()->active()->orderBy('name')->get(['id', 'name', 'code']),
            'activities' => $activities,
            'users' => SchoolOnboardingService::assignableUsersQuery(array_filter([
                $school->sales_owner_id,
                $school->implementation_owner_id,
                ...$school->checklistItems->pluck('assigned_to_user_id')->all(),
            ]))->orderBy('name')->get(['id', 'name']),
            'can' => [
                'update' => $request->user()->can('update', $school),
                'delete' => $request->user()->can('delete', $school),
            ],
        ]);
    }

    public function edit(Request $request, CrmSchool $school): Response
    {
        $this->authorize('update', $school);
        $school->load('branches');

        return Inertia::render('crm/schools/form', [
            'mode' => 'edit',
            'school' => $school,
            ...$this->formLookups($request->user(), $school),
        ]);
    }

    public function update(Request $request, CrmSchool $school): RedirectResponse
    {
        $this->authorize('update', $school);

        $data = $this->validateSchool($request, $school);
        $this->service->update($school, $data, $request->user());

        return redirect()->route('crm.schools.show', $school)->with('success', 'School updated.');
    }

    public function destroy(Request $request, CrmSchool $school): RedirectResponse
    {
        $this->authorize('delete', $school);

        $this->service->archive($school, $request->user());

        return redirect()->route('crm.schools.index')->with('success', 'School archived.');
    }

    public function checklistStore(Request $request, CrmSchool $school): RedirectResponse
    {
        $this->authorize('update', $school);

        $validStages = array_keys(CrmSchool::stageLabelMap());

        $data = $request->validate([
            'stage_key' => ['required', 'string', Rule::in($validStages)],
            'group_name' => ['nullable', 'string', 'max:128'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'assigned_to_user_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value && ! SchoolOnboardingService::isUserIdAssignable((int) $value)) {
                        $fail('The selected assignee does not have permission to be assigned a school or a lead.');
                    }
                },
            ],
            'due_date' => ['nullable', 'date'],
            'remind_days_before' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        $this->service->saveChecklistItem($school, null, $data, $request->user());

        return back()->with('success', 'Onboarding checklist task added.');
    }

    public function checklistUpdate(Request $request, CrmSchool $school, CrmSchoolChecklistItem $item): RedirectResponse
    {
        $this->authorize('update', $school);
        abort_unless((int) $item->school_id === (int) $school->id, 404);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'group_name' => ['nullable', 'string', 'max:128'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'string', Rule::in(['pending', 'in_progress', 'completed', 'skipped'])],
            'assigned_to_user_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value && ! SchoolOnboardingService::isUserIdAssignable((int) $value)) {
                        $fail('The selected assignee does not have permission to be assigned a school or a lead.');
                    }
                },
            ],
            'due_date' => ['nullable', 'date'],
            'remind_days_before' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        $this->service->saveChecklistItem($school, $item, $data, $request->user());

        return back()->with('success', 'Checklist item updated.');
    }

    public function checklistToggle(Request $request, CrmSchool $school, CrmSchoolChecklistItem $item): RedirectResponse
    {
        $this->authorize('update', $school);
        abort_unless((int) $item->school_id === (int) $school->id, 404);

        $this->service->toggleChecklistItem($school, $item, $request->user());

        return back()->with('success', 'Checklist status updated.');
    }

    public function branchStore(Request $request, CrmSchool $school): RedirectResponse
    {
        $this->authorize('update', $school);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:64'],
            'student_count' => ['nullable', 'integer', 'min:0'],
            'grade_from' => ['nullable', 'string', 'max:32'],
            'grade_to' => ['nullable', 'string', 'max:32'],
            'is_main' => ['nullable', 'boolean'],
        ]);

        $this->service->saveBranch($school, null, $data, $request->user());

        return back()->with('success', 'Branch added.');
    }

    public function branchUpdate(Request $request, CrmSchool $school, CrmSchoolBranch $branch): RedirectResponse
    {
        $this->authorize('update', $school);
        abort_unless((int) $branch->school_id === (int) $school->id, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:64'],
            'student_count' => ['nullable', 'integer', 'min:0'],
            'grade_from' => ['nullable', 'string', 'max:32'],
            'grade_to' => ['nullable', 'string', 'max:32'],
            'is_main' => ['nullable', 'boolean'],
        ]);

        $this->service->saveBranch($school, $branch, $data, $request->user());

        return back()->with('success', 'Branch updated.');
    }

    public function branchDestroy(Request $request, CrmSchool $school, CrmSchoolBranch $branch): RedirectResponse
    {
        $this->authorize('update', $school);
        abort_unless((int) $branch->school_id === (int) $school->id, 404);

        $this->service->deleteBranch($school, $branch, $request->user());

        return back()->with('success', 'Branch removed.');
    }

    public function documentStore(Request $request, CrmSchool $school): RedirectResponse
    {
        $this->authorize('update', $school);

        $data = $request->validate([
            'document_category_id' => ['required', 'integer', 'exists:lookups,id'],
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx'],
        ]);

        $this->service->uploadDocument(
            $school,
            (int) $data['document_category_id'],
            $request->file('file'),
            $request->user(),
        );

        return back()->with('success', 'School KYC document uploaded and marked as Received.');
    }

    public function documentDownload(Request $request, CrmSchool $school, CustomerDocument $document): StreamedResponse
    {
        $this->authorize('view', $school);
        abort_unless($school->customer_id !== null && (int) $document->customer_id === (int) $school->customer_id, 404);

        return Storage::disk($document->disk)->download($document->path, $document->original_filename);
    }

    public function documentDestroy(Request $request, CrmSchool $school, CustomerDocument $document): RedirectResponse
    {
        $this->authorize('update', $school);
        abort_unless($school->customer_id !== null && (int) $document->customer_id === (int) $school->customer_id, 404);

        $this->service->deleteDocument($school, $document, $request->user());

        return back()->with('success', 'Document removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchool(Request $request, ?CrmSchool $school = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('crm_schools', 'code')->ignore($school?->id),
            ],
            'school_type_id' => ['nullable', 'integer', 'exists:lookups,id'],
            'lead_source_id' => ['nullable', 'integer'],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string'],
            'bank_manager_name' => ['nullable', 'string', 'max:255'],
            'bank_manager_phone' => ['nullable', 'string', 'max:64'],
            'bank_manager_branch_name' => ['nullable', 'string', 'max:255'],
            'district_name' => ['nullable', 'string', 'max:255'],
            'district_manager_name' => ['nullable', 'string', 'max:255'],
            'district_manager_phone' => ['nullable', 'string', 'max:64'],
            'total_student_count' => ['nullable', 'integer', 'min:0'],
            'grade_from' => ['nullable', 'string', 'max:32'],
            'grade_to' => ['nullable', 'string', 'max:32'],
            'sales_owner_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value && ! SchoolOnboardingService::isUserIdAssignable((int) $value)) {
                        $fail('The selected sales owner does not have permission to be assigned a school or a lead.');
                    }
                },
            ],
            'implementation_owner_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value && ! SchoolOnboardingService::isUserIdAssignable((int) $value)) {
                        $fail('The selected implementation owner does not have permission to be assigned a school or a lead.');
                    }
                },
            ],
            'status' => ['nullable', 'string', Rule::in(array_keys((array) config('crm_schools.statuses', [])))],
            'notes' => ['nullable', 'string'],
            'branches' => ['nullable', 'array'],
            'branches.*.name' => ['required_with:branches', 'string', 'max:255'],
            'branches.*.address' => ['nullable', 'string'],
            'branches.*.contact_name' => ['nullable', 'string', 'max:255'],
            'branches.*.contact_phone' => ['nullable', 'string', 'max:64'],
            'branches.*.student_count' => ['nullable', 'integer', 'min:0'],
            'branches.*.grade_from' => ['nullable', 'string', 'max:32'],
            'branches.*.grade_to' => ['nullable', 'string', 'max:32'],
            'branches.*.is_main' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formLookups(User $user, ?CrmSchool $school = null): array
    {
        $existingUserIds = array_filter([
            $school?->sales_owner_id,
            $school?->implementation_owner_id,
        ]);

        return [
            'schoolTypes' => Lookup::optionsFor('school_types'),
            'leadSources' => LeadSource::query()->where('is_active', true)->orderBy('position')->get(['id', 'name']),
            'users' => SchoolOnboardingService::assignableUsersQuery($existingUserIds)->orderBy('name')->get(['id', 'name', 'email']),
            'organizationalUnits' => OrganizationalUnit::query()->operating()->orderBy('name')->get(['id', 'name', 'code']),
            'projects' => Project::query()->visibleTo($user)->orderBy('name')->get(['id', 'name', 'project_number']),
            'statuses' => collect((array) config('crm_schools.statuses', []))
                ->map(fn ($label, $key) => ['key' => (string) $key, 'label' => (string) $label])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function stageOptions(): array
    {
        return collect(CrmSchool::stageLabelMap())
            ->map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function kycStatusOptions(): array
    {
        return collect((array) config('crm_schools.kyc_statuses', []))
            ->map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
            ])
            ->values()
            ->all();
    }
}

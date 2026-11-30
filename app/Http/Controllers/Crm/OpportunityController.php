<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Enums\Finance\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreOpportunityRequest;
use App\Http\Requests\Crm\TransitionOpportunityRequest;
use App\Http\Requests\Crm\UpdateOpportunityRequest;
use App\Models\Activity;
use App\Models\FinanceInvoice;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\Crm\CrmUnitResolver;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\FollowUpService;
use App\Services\Crm\NumberSequenceService;
use App\Services\Crm\OpportunityPipelineService;
use App\Services\Crm\OpportunityQuotingService;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\CrmStats;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OpportunityController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly OpportunityPipelineService $pipeline,
        private readonly CustomFieldService $customFields,
        private readonly OpportunityQuotingService $quoting,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Opportunity::class);

        return Inertia::render('crm/opportunities/index', [
            'filters' => [
                'stage' => $request->integer('stage') ?: null,
                'status' => (string) $request->query('status', ''),
            ],
            'stages' => PipelineStage::query()->orderBy('sort_order')->get(['id', 'name']),
            'stats' => CrmStats::opportunities($request->user()),
            'owners' => $this->opportunityOwnerOptions(),
            'organizationalUnits' => CrmUnitResolver::crmAccessibleUnitsQuery()->get(['id', 'name']),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Opportunity::class);

        return Inertia::render('crm/opportunities/create', [
            ...$this->lookups(true),
            'can_assign' => auth()->user()?->can('crm_opportunities.assign') ?? false,
        ]);
    }

    public function store(StoreOpportunityRequest $request): RedirectResponse
    {
        $this->authorize('create', Opportunity::class);

        $opportunity = DB::transaction(function () use ($request) {
            $data = $request->safe()->except(['line_items', 'custom_fields']);
            $actor = $request->user();
            if (! $actor->can('crm_opportunities.assign')) {
                $data['owner_id'] = $actor->id;
                $data['assigned_to_id'] = $actor->id;
                unset($data['organizational_unit_id']);
            } else {
                $data['owner_id'] = $data['owner_id'] ?? $actor->id;
            }
            $data['number'] = $this->numbers->next('opportunity');
            if (empty($data['pipeline_stage_id'])) {
                $data['pipeline_stage_id'] = PipelineStage::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->value('id');
            }

            abort_if($data['pipeline_stage_id'] === null, 422, 'No pipeline stage is configured.');

            $opportunity = Opportunity::query()->create($data);
            $this->quoting->syncLineItems($opportunity, $request->input('line_items', []));
            $this->pipeline->recordInitialStage($opportunity, $request->user());
            $this->saveCustomFields(CrmEntityType::Opportunity, $opportunity->id, $request->input('custom_fields'));
            app(FollowUpService::class)->scheduleFor($opportunity, 'created', $request->user());

            return $opportunity;
        });

        $actor = $request->user();
        $recipientIds = array_values(array_unique(array_filter([
            $opportunity->assigned_to_id ? (int) $opportunity->assigned_to_id : null,
            $opportunity->owner_id ? (int) $opportunity->owner_id : null,
        ], fn ($id) => $id !== null && $id !== (int) $actor->id)));

        if ($recipientIds !== []) {
            $recipients = User::query()->whereIn('id', $recipientIds)->get();
            if ($recipients->isNotEmpty()) {
                app(NotificationDispatcher::class)->send(
                    eventKey: 'crm.opportunity.assigned',
                    recipients: $recipients,
                    title: "New opportunity assigned: {$opportunity->name} ({$opportunity->number})",
                    body: "{$actor->name} assigned opportunity {$opportunity->number} ({$opportunity->name}) to you.",
                    url: "/crm/opportunities/{$opportunity->id}",
                    meta: ['opportunity_id' => $opportunity->id, 'number' => $opportunity->number],
                    subjectType: Opportunity::class,
                    subjectId: $opportunity->id,
                );
            }
        }

        return redirect()->route('crm.opportunities.show', $opportunity)->with('success', 'Opportunity created.');
    }

    public function show(Opportunity $opportunity): Response
    {
        $this->authorize('view', $opportunity);
        $opportunity->load([
            'stage',
            'lead',
            'customer.organization',
            'customer.contact',
            'organization',
            'primaryContact',
            'owner',
            'assignedTo',
            'organizationalUnit:id,name',
            'stageHistories.fromStage',
            'stageHistories.toStage',
            'stageHistories.changedBy',
            'lineItems.product',
        ]);

        $allowed = $opportunity->stage?->allowedNextStages()->orderBy('sort_order')->get() ?? collect();

        $linkedInvoices = FinanceInvoice::query()
            ->where('opportunity_id', $opportunity->id)
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->orderByDesc('issue_date')
            ->get(['id', 'invoice_number', 'status', 'total', 'balance_due', 'currency']);

        return Inertia::render('crm/opportunities/show', [
            ...$this->lookups(true),
            'opportunity' => $opportunity,
            'allowedStages' => $allowed,
            'financeInvoices' => [
                'can_create' => request()->user()?->can('create', FinanceInvoice::class) ?? false,
                'count' => $linkedInvoices->count(),
                'total_invoiced' => (float) $linkedInvoices->sum('total'),
                'items' => $linkedInvoices->map(fn (FinanceInvoice $inv): array => [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'status' => $inv->effectiveStatus()->label(),
                    'total' => (float) $inv->total,
                    'balance_due' => (float) $inv->balance_due,
                    'currency' => $inv->currency,
                ])->all(),
            ],
            'activities' => Activity::query()
                ->where('related_type', CrmEntityType::Opportunity)
                ->where('related_id', $opportunity->id)
                ->latest()
                ->get(),
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Opportunity, $opportunity->id),
        ]);
    }

    public function edit(Opportunity $opportunity): Response
    {
        $this->authorize('update', $opportunity);
        $opportunity->load([
            'lineItems',
            'customer',
            'organization',
            'primaryContact',
            'stage',
            'owner',
            'assignedTo',
            'organizationalUnit:id,name',
        ]);

        return Inertia::render('crm/opportunities/edit', [
            ...$this->lookups(true),
            'can_assign' => auth()->user()?->can('assign', $opportunity) ?? false,
            'opportunity' => $opportunity,
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Opportunity, $opportunity->id),
        ]);
    }

    public function update(UpdateOpportunityRequest $request, Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('update', $opportunity);

        $data = $request->safe()->except(['line_items', 'custom_fields']);

        $ownerId = $data['owner_id'] ?? $opportunity->owner_id;
        $assignedToId = $data['assigned_to_id'] ?? $opportunity->assigned_to_id;

        $ownerChanged = (int) $ownerId !== (int) $opportunity->owner_id;
        $assignedChanged = (int) ($assignedToId ?? 0) !== (int) ($opportunity->assigned_to_id ?? 0);

        if ($ownerChanged || $assignedChanged) {
            $this->authorize('assign', $opportunity);
        }

        // Auto-update team attribution on reassignment while open; freeze once Won unless explicitly overridden.
        if (! $request->filled('organizational_unit_id')) {
            unset($data['organizational_unit_id']);
            if ($opportunity->won_at === null && ($ownerChanged || $assignedChanged)) {
                $resolvedUnit = app(CrmUnitResolver::class)->resolve(
                    $assignedToId ? (int) $assignedToId : null,
                    $ownerId ? (int) $ownerId : null,
                );
                if ($resolvedUnit !== null) {
                    $data['organizational_unit_id'] = $resolvedUnit;
                }
            }
        } elseif ((int) $data['organizational_unit_id'] !== (int) ($opportunity->organizational_unit_id ?? 0)) {
            $this->authorize('assign', $opportunity);
        }

        DB::transaction(function () use ($request, $opportunity, $data) {
            $opportunity->update($data);
            $this->quoting->syncLineItems($opportunity, $request->input('line_items', []));
            $this->saveCustomFields(CrmEntityType::Opportunity, $opportunity->id, $request->input('custom_fields'));
        });

        if ($ownerChanged || $assignedChanged) {
            $actor = $request->user();
            $recipientIds = array_values(array_unique(array_filter([
                $assignedChanged && $opportunity->assigned_to_id ? (int) $opportunity->assigned_to_id : null,
                $ownerChanged && $opportunity->owner_id ? (int) $opportunity->owner_id : null,
            ], fn ($id) => $id !== null && $id !== (int) $actor->id)));

            if ($recipientIds !== []) {
                $recipients = User::query()->whereIn('id', $recipientIds)->get();
                if ($recipients->isNotEmpty()) {
                    app(NotificationDispatcher::class)->send(
                        eventKey: 'crm.opportunity.assigned',
                        recipients: $recipients,
                        title: "Opportunity assigned to you: {$opportunity->name} ({$opportunity->number})",
                        body: "{$actor->name} assigned opportunity {$opportunity->number} ({$opportunity->name}) to you.",
                        url: "/crm/opportunities/{$opportunity->id}",
                        meta: ['opportunity_id' => $opportunity->id, 'number' => $opportunity->number],
                        subjectType: Opportunity::class,
                        subjectId: $opportunity->id,
                    );
                }
            }
        }

        return redirect()->route('crm.opportunities.show', $opportunity)->with('success', 'Opportunity updated.');
    }

    public function destroy(Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('delete', $opportunity);
        $opportunity->delete();

        return redirect()->route('crm.opportunities.index')->with('success', 'Opportunity archived.');
    }

    public function transition(TransitionOpportunityRequest $request, Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('changeStage', $opportunity);

        $this->pipeline->transition(
            $opportunity,
            $request->integer('pipeline_stage_id'),
            $request->user(),
            $request->input('note'),
            $request->input('lost_reason'),
        );

        return back()->with('success', 'Pipeline stage updated.');
    }

    public function syncQuotes(Request $request, Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('update', $opportunity);

        $validated = $request->validate([
            'line_items' => ['required', 'array'],
            'line_items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'line_items.*.product_plan_id' => ['nullable', 'integer', 'exists:product_plans,id'],
            'line_items.*.product_name' => ['nullable', 'string', 'max:255'],
            'line_items.*.product_sku' => ['nullable', 'string', 'max:100'],
            'line_items.*.description' => ['nullable', 'string', 'max:500'],
            'line_items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'line_items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'line_items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $this->quoting->syncLineItems($opportunity, $validated['line_items']);

        return back()->with('success', 'Quoted items updated successfully.');
    }

    /**
     * @return Collection<int, array{id: int, name: string}>
     */
    protected function opportunityOwnerOptions(): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->where(function (Builder $query): void {
                $query->whereHas('roles.permissions', fn ($p) => $p->where('name', 'crm_opportunities.create'))
                    ->orWhereHas('permissionGrants', fn ($g) => $g->where('effect', 'allow')
                        ->whereNull('revoked_at')
                        ->whereNull('expires_at')
                        ->whereHas('permission', fn ($p) => $p->where('name', 'crm_opportunities.create')))
                    ->orWhereHas('employeeProfile.memberships.roles.permissions', fn ($p) => $p->where('name', 'crm_opportunities.create'));
            })
            ->whereDoesntHave('permissionGrants', fn ($g) => $g->where('effect', 'deny')
                ->whereNull('revoked_at')
                ->whereNull('expires_at')
                ->whereHas('permission', fn ($p) => $p->where('name', 'crm_opportunities.create')))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->filter(fn (User $user) => $user->can('crm_opportunities.create'))
            ->values();
    }
}

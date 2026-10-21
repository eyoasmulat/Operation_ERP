<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreOpportunityRequest;
use App\Http\Requests\Crm\TransitionOpportunityRequest;
use App\Http\Requests\Crm\UpdateOpportunityRequest;
use App\Models\Activity;
use App\Models\Opportunity;
use App\Models\OpportunityLineItem;
use App\Models\PipelineStage;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\NumberSequenceService;
use App\Services\Crm\OpportunityPipelineService;
use App\Support\CrmListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Opportunity::class);

        $query = Opportunity::query()->with(['stage', 'customer.organization', 'customer.contact', 'owner']);
        CrmListQuery::apply(
            $query,
            $request,
            ['number', 'name'],
            ['number' => 'number', 'name' => 'name', 'amount' => 'estimated_amount', 'created' => 'created_at'],
            'created',
            'desc',
            'pipeline_stage_id',
        );

        if ($request->filled('stage') && $request->query('status') === null) {
            $query->where('pipeline_stage_id', $request->integer('stage'));
        }

        return Inertia::render('crm/opportunities/index', [
            'filters' => $request->only(['search', 'status', 'stage', 'sort', 'direction']),
            'opportunities' => $query->paginate(15)->withQueryString(),
            'stages' => PipelineStage::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Opportunity::class);

        return Inertia::render('crm/opportunities/create', $this->lookups(true));
    }

    public function store(StoreOpportunityRequest $request): RedirectResponse
    {
        $this->authorize('create', Opportunity::class);

        $opportunity = DB::transaction(function () use ($request) {
            $data = $request->safe()->except(['line_items', 'custom_fields']);
            $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;
            $data['number'] = $this->numbers->next('opportunity');
            $opportunity = Opportunity::query()->create($data);
            $this->syncLineItems($opportunity, $request->input('line_items', []));
            $this->pipeline->recordInitialStage($opportunity, $request->user());
            $this->saveCustomFields(CrmEntityType::Opportunity, $opportunity->id, $request->input('custom_fields'));

            return $opportunity;
        });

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
            'stageHistories.fromStage',
            'stageHistories.toStage',
            'stageHistories.changedBy',
            'lineItems.product',
        ]);

        $allowed = $opportunity->stage?->allowedNextStages()->orderBy('sort_order')->get() ?? collect();

        return Inertia::render('crm/opportunities/show', [
            ...$this->lookups(true),
            'opportunity' => $opportunity,
            'allowedStages' => $allowed,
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
        $opportunity->load('lineItems');

        return Inertia::render('crm/opportunities/edit', [
            ...$this->lookups(true),
            'opportunity' => $opportunity,
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Opportunity, $opportunity->id),
        ]);
    }

    public function update(UpdateOpportunityRequest $request, Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('update', $opportunity);

        $data = $request->safe()->except(['line_items', 'custom_fields']);

        if ((int) $data['owner_id'] !== (int) $opportunity->owner_id || (int) ($data['assigned_to_id'] ?? 0) !== (int) ($opportunity->assigned_to_id ?? 0)) {
            $this->authorize('assign', $opportunity);
        }

        DB::transaction(function () use ($request, $opportunity, $data) {
            $opportunity->update($data);
            $this->syncLineItems($opportunity, $request->input('line_items', []));
            $this->saveCustomFields(CrmEntityType::Opportunity, $opportunity->id, $request->input('custom_fields'));
        });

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

        if ($request->filled('lost_reason')) {
            $opportunity->update(['lost_reason' => $request->string('lost_reason')]);
        }

        $this->pipeline->transition(
            $opportunity,
            $request->integer('pipeline_stage_id'),
            $request->user(),
            $request->input('note'),
        );

        return back()->with('success', 'Pipeline stage updated.');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncLineItems(Opportunity $opportunity, array $items): void
    {
        $opportunity->lineItems()->delete();

        foreach (array_values($items) as $index => $item) {
            OpportunityLineItem::query()->create([
                'opportunity_id' => $opportunity->id,
                'product_id' => $item['product_id'],
                'description' => $item['description'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'currency' => $opportunity->currency,
                'sort_order' => $index,
            ]);
        }
    }
}

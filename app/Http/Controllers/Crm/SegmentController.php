<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CrmSegment;
use App\Models\LeadSource;
use App\Models\Lookup;
use App\Services\Crm\CrmAuditService;
use App\Services\Crm\SegmentEvaluationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SegmentController extends Controller
{
    public function __construct(
        private readonly SegmentEvaluationService $segments,
        private readonly CrmAuditService $audit,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CrmSegment::class);

        $user = $request->user();
        $entityType = $request->query('entity_type');

        $query = CrmSegment::query()
            ->accessibleBy($user, 'crm_segments.view')
            ->with(['owner:id,name'])
            ->withCount('members');

        if (filled($entityType)) {
            $query->where('entity_type', $entityType);
        }

        $segments = $query->latest()->paginate(15)->withQueryString();

        // Calculate live member counts for each segment in current page
        $segments->getCollection()->transform(function (CrmSegment $segment) use ($user) {
            $segment->evaluated_count = $this->segments->count($segment, $user);

            return $segment;
        });

        return Inertia::render('crm/segments/index', [
            'segments' => $segments,
            'filters' => [
                'entity_type' => $entityType ?? '',
            ],
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'campaigns' => Campaign::query()->accessibleBy($user, 'crm_campaigns.view')->orderBy('name')->get(['id', 'name', 'number']),
            'statuses' => Lookup::query()->where('type', 'lead_statuses')->where('is_active', true)->orderBy('position')->get(['code', 'name']),
            'entityTypes' => [
                ['value' => 'lead', 'label' => 'Leads'],
                ['value' => 'contact', 'label' => 'Contacts'],
                ['value' => 'customer', 'label' => 'Customers'],
                ['value' => 'organization', 'label' => 'Organizations'],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CrmSegment::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'entity_type' => ['required', 'string', Rule::in(['lead', 'contact', 'customer', 'organization'])],
            'segment_type' => ['required', 'string', Rule::in(['dynamic', 'static'])],
            'filter_rules_json' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'entity_ids' => ['nullable', 'array'],
            'entity_ids.*' => ['integer'],
        ]);

        $actor = $request->user();
        $segment = CrmSegment::query()->create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'entity_type' => $validated['entity_type'],
            'segment_type' => $validated['segment_type'],
            'filter_rules_json' => $validated['filter_rules_json'] ?? [],
            'owner_id' => $actor->id,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        if ($segment->segment_type === 'static' && ! empty($validated['entity_ids'])) {
            $this->segments->syncStaticMembers($segment, $validated['entity_ids'], $actor);
        }

        $this->audit->record($segment, 'created', $actor, [
            'name' => $segment->name,
            'entity_type' => $segment->entity_type,
            'segment_type' => $segment->segment_type,
        ]);

        return redirect()->back()->with('success', "Segment '{$segment->name}' created.");
    }

    public function show(CrmSegment $segment, Request $request): JsonResponse|Response
    {
        $this->authorize('view', $segment);

        $user = $request->user();
        $preview = $this->segments->evaluate($segment, $user, 50);
        $totalCount = $this->segments->count($segment, $user);

        if ($request->wantsJson()) {
            return response()->json([
                'segment' => $segment,
                'preview' => $preview,
                'total_count' => $totalCount,
            ]);
        }

        return Inertia::render('crm/segments/show', [
            'segment' => $segment->load('owner:id,name'),
            'preview' => $preview,
            'totalCount' => $totalCount,
        ]);
    }

    public function update(CrmSegment $segment, Request $request): RedirectResponse
    {
        $this->authorize('update', $segment);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'filter_rules_json' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'entity_ids' => ['nullable', 'array'],
            'entity_ids.*' => ['integer'],
        ]);

        $actor = $request->user();

        $segment->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'filter_rules_json' => $validated['filter_rules_json'] ?? $segment->filter_rules_json,
            'is_active' => $validated['is_active'] ?? $segment->is_active,
        ]);

        if ($segment->segment_type === 'static' && isset($validated['entity_ids'])) {
            $this->segments->syncStaticMembers($segment, $validated['entity_ids'], $actor);
        }

        $this->audit->record($segment, 'updated', $actor, [
            'name' => $segment->name,
            'is_active' => $segment->is_active,
        ]);

        return redirect()->back()->with('success', "Segment '{$segment->name}' updated.");
    }

    public function destroy(CrmSegment $segment, Request $request): RedirectResponse
    {
        $this->authorize('delete', $segment);

        $actor = $request->user();
        $this->audit->record($segment, 'deleted', $actor, [
            'name' => $segment->name,
        ]);

        $segment->delete();

        return redirect()->back()->with('success', "Segment '{$segment->name}' archived.");
    }
}

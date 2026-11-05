<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreOrganizationRequest;
use App\Http\Requests\Crm\UpdateOrganizationRequest;
use App\Models\Activity;
use App\Models\Lookup;
use App\Models\Organization;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\DuplicateMergeService;
use App\Services\Crm\NumberSequenceService;
use App\Support\CrmStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CustomFieldService $customFields,
    ) {}

    public function index(): Response
    {
        $this->authorize('viewAny', Organization::class);

        $visible = fn () => Organization::query()->accessibleBy(auth()->user(), 'crm_organizations.view');

        $configured = Lookup::optionsFor('industries');
        $existing = $visible()->whereNotNull('industry')->where('industry', '!=', '')->distinct()->pluck('industry')->all();
        $industries = collect($configured)->pluck('label')->merge($existing)->filter()->unique()->sort()->values();

        return Inertia::render('crm/organizations/index', [
            'stats' => CrmStats::organizations(auth()->user()),
            'industries' => $industries,
            'cities' => $visible()->whereNotNull('city')->where('city', '!=', '')->distinct()->orderBy('city')->pluck('city')->values(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Organization::class);

        return Inertia::render('crm/organizations/create', $this->lookups());
    }

    public function store(StoreOrganizationRequest $request): RedirectResponse
    {
        $this->authorize('create', Organization::class);

        $data = $request->safe()->except('custom_fields');
        $this->syncLookups($data);
        $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;
        $data['number'] = $this->numbers->next('organization');
        $organization = Organization::query()->create($data);
        $this->saveCustomFields(CrmEntityType::Organization, $organization->id, $request->input('custom_fields'));

        return redirect()->route('crm.organizations.show', $organization)->with('success', 'Organization created.');
    }

    public function show(Organization $organization): Response
    {
        $this->authorize('view', $organization);
        $organization->load(['contacts', 'customers']);

        return Inertia::render('crm/organizations/show', [
            ...$this->lookups(),
            'organization' => $organization,
            'activities' => Activity::query()
                ->where('related_type', CrmEntityType::Organization)
                ->where('related_id', $organization->id)
                ->latest()
                ->get(),
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Organization, $organization->id),
        ]);
    }

    public function edit(Organization $organization): Response
    {
        $this->authorize('update', $organization);

        return Inertia::render('crm/organizations/edit', [
            ...$this->lookups(),
            'organization' => $organization,
            'customFields' => $this->customFields->valuesFor(CrmEntityType::Organization, $organization->id),
        ]);
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization): RedirectResponse
    {
        $this->authorize('update', $organization);
        $data = $request->safe()->except('custom_fields');
        $this->syncLookups($data);
        $organization->update($data);
        $this->saveCustomFields(CrmEntityType::Organization, $organization->id, $request->input('custom_fields'));

        return redirect()->route('crm.organizations.show', $organization)->with('success', 'Organization updated.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncLookups(array &$data): void
    {
        $lookup = null;

        if (! empty($data['industry_id'])) {
            $lookup = Lookup::query()->where('type', 'industries')->find($data['industry_id']);
        } elseif (! empty($data['industry'])) {
            $lookup = Lookup::query()
                ->where('type', 'industries')
                ->where(function ($q) use ($data) {
                    $q->where('code', $data['industry'])
                        ->orWhere('name', $data['industry']);
                })
                ->first();
        }

        if ($lookup !== null) {
            $data['industry_id'] = $lookup->id;
            $data['industry'] = $lookup->name;
        }

        if (! empty($data['organization_type_id'])) {
            $typeLookup = Lookup::query()->where('type', 'organization_types')->find($data['organization_type_id']);
            if ($typeLookup !== null) {
                $data['organization_type_id'] = $typeLookup->id;
            }
        }
    }

    public function destroy(Organization $organization): RedirectResponse
    {
        $this->authorize('delete', $organization);
        $organization->delete();

        return redirect()->route('crm.organizations.index')->with('success', 'Organization archived.');
    }

    public function merge(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorize('update', $organization);

        $validated = $request->validate([
            'losing_organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $losing = Organization::findOrFail($validated['losing_organization_id']);
        $this->authorize('delete', $losing);

        app(DuplicateMergeService::class)->mergeOrganizations(
            $organization,
            $losing,
            $request->user(),
            $validated['reason'] ?? null
        );

        return redirect()->route('crm.organizations.show', $organization)
            ->with('success', "Organization {$losing->name} merged into {$organization->name}.");
    }
}

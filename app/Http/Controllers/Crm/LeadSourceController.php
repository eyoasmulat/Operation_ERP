<?php
namespace App\Http\Controllers\Crm;
use App\Http\Controllers\Controller;
use App\Models\LeadSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Validation\Rule;

class LeadSourceController extends Controller
{
    /**
     * Display all lead sources.
     */
    public function index(): Response
    {
        return Inertia::render('crm/settings/lead-sources', [
            'sources' => LeadSource::query()
                ->withCount('leads')
                ->orderBy('name')
                ->get()
                ->map(fn (LeadSource $source) => [
                    'id' => $source->id,
                    'name' => $source->name,
                    'is_active' => (bool) $source->is_active,
                    'leads_count' => $source->leads_count,
                ]),

            'canManage' => true,
        ]);
    }

    /**
     * Create a new lead source.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('lead_sources', 'name'),
            ],
        ]);

        LeadSource::create([
            'name' => trim($validated['name']),
            'is_active' => true,
        ]);

        return back()->with('success', 'Lead source created successfully.');
    }

    /**
     * Update an existing lead source.
     */
    public function update(Request $request, LeadSource $leadSource): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('lead_sources', 'name')->ignore($leadSource->id),
            ],
        ]);

        $leadSource->update([
            'name' => trim($validated['name']),
        ]);

        return back()->with('success', 'Lead source updated successfully.');
    }

    /**
     * Activate or deactivate a lead source.
     */
    public function toggleStatus(LeadSource $leadSource): RedirectResponse
    {
        $leadSource->update([
            'is_active' => ! $leadSource->is_active,
        ]);

        return back()->with(
            'success',
            'Lead source ' . ($leadSource->is_active ? 'activated' : 'deactivated') . ' successfully.'
        );
    }
}

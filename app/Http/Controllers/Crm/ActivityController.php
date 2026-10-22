<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreActivityRequest;
use App\Http\Requests\Crm\UpdateActivityRequest;
use App\Models\Activity;
use App\Services\Crm\ActivityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(private readonly ActivityService $activities) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Activity::class);

        return Inertia::render('crm/activities/index', [
            'filters' => [
                'status' => (string) $request->query('status', ''),
                'type' => (string) $request->query('type', ''),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Activity::class);

        return Inertia::render('crm/activities/create', [
            ...$this->lookups(),
            'relatedOptions' => $this->relatedOptions(),
            'defaults' => [
                'related_type' => $request->query('related_type'),
                'related_id' => $request->query('related_id'),
            ],
        ]);
    }

    public function store(StoreActivityRequest $request): RedirectResponse
    {
        $this->authorize('create', Activity::class);

        $data = $request->safe()->except('participant_ids');
        $activity = $this->activities->create(
            $data,
            $request->user(),
            $request->input('participant_ids', []),
        );

        return redirect()->route('crm.activities.show', $activity)->with('success', 'Activity created.');
    }

    public function show(Activity $activity): Response
    {
        $this->authorize('view', $activity);
        $activity->load(['owner', 'assignedTo', 'participants']);

        return Inertia::render('crm/activities/show', [
            ...$this->lookups(),
            'relatedOptions' => $this->relatedOptions(),
            'activity' => $activity,
        ]);
    }

    public function edit(Activity $activity): Response
    {
        $this->authorize('update', $activity);
        $activity->load('participants');

        return Inertia::render('crm/activities/edit', [
            ...$this->lookups(),
            'relatedOptions' => $this->relatedOptions(),
            'activity' => $activity,
        ]);
    }

    public function update(UpdateActivityRequest $request, Activity $activity): RedirectResponse
    {
        $this->authorize('update', $activity);
        $this->activities->update(
            $activity,
            $request->safe()->except('participant_ids'),
            $request->user(),
            $request->input('participant_ids', []),
        );

        return redirect()->route('crm.activities.show', $activity)->with('success', 'Activity updated.');
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        $this->authorize('delete', $activity);
        $activity->delete();

        return redirect()->route('crm.activities.index')->with('success', 'Activity archived.');
    }
}

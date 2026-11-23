<?php

namespace App\Http\Controllers\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreActivityRequest;
use App\Http\Requests\Crm\UpdateActivityRequest;
use App\Models\Activity;
use App\Models\Lookup;
use App\Models\User;
use App\Services\Crm\ActivityService;
use App\Services\Settings\SettingsService;
use App\Support\CrmStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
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
            'stats' => CrmStats::activities($request->user()),
            'statuses' => $this->choices(ActivityStatus::cases()),
            'types' => $this->activityTypes(),
            'owners' => User::query()->activeWithAnyPermission(['crm_activities.view', 'crm_activities.create', 'crm_activities.update'])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Activity::class);

        return Inertia::render('crm/activities/create', [
            ...$this->formData(),
            'defaults' => [
                'type' => $request->query('type'),
                'related_type' => $request->query('related_type'),
                'related_id' => $request->query('related_id'),
            ],
            'minAdvanceHours' => (int) app(SettingsService::class)->get('crm.meeting_min_advance_hours', config('crm.meeting_min_advance_hours', 2)),
            'minAdvanceHours' => (int) app(SettingsService::class)->get('crm.meeting_min_advance_hours', config('crm.meeting_min_advance_hours', 2)),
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

        return redirect()->route('crm.activities.show', $activity)
            ->with('success', $activity->wasRecentlyCreated ? 'Activity created.' : 'This activity already exists.');
    }

    public function show(Activity $activity): Response
    {
        $this->authorize('view', $activity);
        $activity->load([
            'owner', 'assignedTo', 'performedBy', 'participants',
            'externalAttendees.contact', 'externalAttendees.lead',
            'hostMeeting.attachments.uploader', 'links',
        ]);

        return Inertia::render('crm/activities/show', [
            'relatedOptions' => $this->relatedOptions(),
            'activity' => $activity,
            'times' => [
                'due' => $this->display($activity->due_at),
                'completed' => $this->display($activity->completed_at),
                'cancelled' => $this->display($activity->cancelled_at),
            ],
        ]);
    }

    public function edit(Activity $activity): Response
    {
        $this->authorize('update', $activity);
        $activity->load(['participants', 'externalAttendees', 'hostMeeting.attachments']);

        return Inertia::render('crm/activities/edit', [
            ...$this->formData(),
            'activity' => $activity,
            'dueAtInput' => $this->display($activity->due_at, 'Y-m-d\TH:i'),
            'minAdvanceHours' => (int) app(SettingsService::class)->get('crm.meeting_min_advance_hours', config('crm.meeting_min_advance_hours', 2)),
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

    public function complete(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorize('update', $activity);
        $this->activities->complete($activity, $request->user());

        return back()->with('success', 'Activity marked as completed.');
    }

    public function cancel(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorize('update', $activity);
        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $this->activities->cancel($activity, $validated['cancellation_reason'], $request->user());

        return back()->with('success', 'Activity marked as cancelled.');
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        $this->authorize('delete', $activity);
        $activity->delete();

        return redirect()->route('crm.activities.index')->with('success', 'Activity archived.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'users' => User::query()->activeWithAnyPermission(['crm_activities.view', 'crm_activities.create', 'crm_activities.update'])->orderBy('name')->get(['id', 'name']),
            'relatedOptions' => $this->relatedOptions(),
            'types' => $this->activityTypes(),
            'statuses' => $this->choices(ActivityStatus::cases()),
            'relatedTypes' => $this->choices(CrmEntityType::cases()),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function activityTypes(): array
    {
        if (Schema::hasTable('lookups')) {
            $types = Lookup::query()
                ->where('type', 'activity_types')
                ->where('is_active', true)
                ->orderBy('position')
                ->get(['code', 'name']);

            if ($types->isNotEmpty()) {
                return $types->map(fn ($t) => ['value' => $t->code, 'label' => $t->name])->values()->all();
            }
        }

        return $this->choices(ActivityType::cases());
    }

    /**
     * @param  array<int, \BackedEnum>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function choices(array $cases): array
    {
        return collect($cases)
            ->map(fn ($case) => ['value' => $case->value, 'label' => str_replace('_', ' ', $case->value)])
            ->values()
            ->all();
    }

    private function display(mixed $value, string $format = 'Y-m-d H:i'): ?string
    {
        return $value ? Carbon::parse($value)->format($format) : null;
    }
}

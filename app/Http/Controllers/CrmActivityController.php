<?php

namespace App\Http\Controllers;

use App\Http\Requests\Crm\StoreActivityRequest;
use App\Models\CrmActivity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class CrmActivityController extends Controller
{
    /**
     * Shared by the lead, customer and opportunity pages.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function summaries(MorphMany $relation): array
    {
        return $relation->latest('id')->limit(10)->get()
            ->map(fn (CrmActivity $activity) => [
                'id' => $activity->id,
                'type' => $activity->type,
                'subject' => $activity->subject,
                'due_at' => $activity->due_at?->toDateString(),
                'completed_at' => $activity->completed_at?->toDateString(),
                'can_update' => Gate::allows('update', $activity),
            ])
            ->all();
    }

    public function store(StoreActivityRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $modelClass = match ($data['related_type']) {
            'lead' => Lead::class,
            'customer' => Customer::class,
            'opportunity' => Opportunity::class,
        };

        $related = $modelClass::findOrFail($data['related_id']);
        Gate::authorize('update', $related);

        $related->activities()->create([
            'type' => $data['type'],
            'subject' => $data['subject'],
            'notes' => $data['notes'] ?? null,
            'due_at' => $data['due_at'] ?? null,
            'created_by_id' => $request->user()->id,
            'assigned_to_id' => $request->user()->id,
        ]);

        return back()->with('status', 'Activity added.');
    }

    public function complete(CrmActivity $activity): RedirectResponse
    {
        Gate::authorize('update', $activity);

        if ($activity->completed_at === null) {
            $activity->update(['completed_at' => now()]);
        }

        return back()->with('status', 'Activity marked as done.');
    }

    public function destroy(CrmActivity $activity): RedirectResponse
    {
        Gate::authorize('delete', $activity);

        $activity->delete();

        return back()->with('status', 'Activity removed.');
    }
}

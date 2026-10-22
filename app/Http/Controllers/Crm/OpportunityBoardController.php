<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\TransitionOpportunityRequest;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Services\Crm\OpportunityPipelineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OpportunityBoardController extends Controller
{
    private const CARDS_PER_STAGE = 100;

    public function __construct(private readonly OpportunityPipelineService $pipeline) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Opportunity::class);

        $user = $request->user();

        $stages = PipelineStage::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->with('allowedNextStages')
            ->get();

        $columns = $stages->map(function (PipelineStage $stage) use ($user): array {
            $query = Opportunity::query()
                ->accessibleBy($user, 'crm_opportunities.view')
                ->where('pipeline_stage_id', $stage->id);
            $total = (clone $query)->count();

            $cards = $query
                ->with(['organization', 'customer.organization', 'customer.contact', 'owner:id,name'])
                ->latest('id')
                ->limit(self::CARDS_PER_STAGE)
                ->get()
                ->map(fn (Opportunity $o): array => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'name' => $o->name,
                    'party' => $o->organization?->name
                        ?? $o->customer?->organization?->name
                        ?? ($o->customer?->contact ? trim($o->customer->contact->first_name.' '.$o->customer->contact->last_name) : null),
                    'amount' => (float) $o->estimated_amount,
                    'currency' => $o->currency,
                    'expected_close_date' => $o->expected_close_date?->toDateString(),
                    'owner' => $o->owner?->name,
                    'can_move' => $user->can('changeStage', $o),
                ])
                ->values();

            return [
                'id' => $stage->id,
                'name' => $stage->name,
                'win_probability' => $stage->win_probability,
                'is_won' => $stage->is_won,
                'is_lost' => $stage->is_lost,
                'next_ids' => $stage->allowedNextStages->pluck('id')->values(),
                'total' => $total,
                'cards' => $cards,
            ];
        })->values();

        return Inertia::render('crm/opportunities/board', ['board' => $columns]);
    }

    public function move(TransitionOpportunityRequest $request, Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('changeStage', $opportunity);

        if ($request->filled('lost_reason')) {
            $opportunity->update(['lost_reason' => $request->string('lost_reason')]);
        }

        // Validates the transition, requires a lost reason for lost stages (see PATCHES.md), writes history + audit.
        $this->pipeline->transition(
            $opportunity,
            $request->integer('pipeline_stage_id'),
            $request->user(),
            $request->input('note'),
        );

        return back()->with('success', 'Opportunity moved.');
    }
}

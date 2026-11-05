<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ReorderPipelineStageRequest;
use App\Http\Requests\Crm\StorePipelineStageRequest;
use App\Http\Requests\Crm\StorePipelineStageTransitionRequest;
use App\Http\Requests\Crm\UpdatePipelineStageRequest;
use App\Models\Lookup;
use App\Models\PipelineStage;
use App\Services\Crm\OpportunityPipelineService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PipelineStageController extends Controller
{
    public function __construct(private readonly OpportunityPipelineService $pipeline) {}

    public function index(): Response
    {
        $this->authorize('viewAny', PipelineStage::class);

        return Inertia::render('crm/settings/pipeline-stages', [
            'stages' => PipelineStage::query()
                ->with(['allowedNextStages:id'])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
            'colors' => Lookup::COLOR_PALETTE,
        ]);
    }

    public function store(StorePipelineStageRequest $request): RedirectResponse
    {
        $this->authorize('create', PipelineStage::class);

        $this->pipeline->createStage($request->safe()->only(['name', 'slug', 'win_probability', 'is_won', 'is_lost', 'color', 'is_active']), $request->user());

        return back()->with('success', 'Pipeline stage created.');
    }

    public function reorder(ReorderPipelineStageRequest $request): RedirectResponse
    {
        $this->authorize('manage', PipelineStage::class);

        $this->pipeline->reorderStages($request->validated('stage_ids'), $request->user());

        return back()->with('success', 'Stage order saved.');
    }

    public function update(UpdatePipelineStageRequest $request, PipelineStage $pipelineStage): RedirectResponse
    {
        $this->authorize('update', $pipelineStage);

        $data = $request->validated();
        if (count($data) === 1 && $request->has('is_active')) {
            $stage = $this->pipeline->setStageActive(
                $pipelineStage,
                $request->boolean('is_active'),
                $request->user(),
            );

            return back()->with('success', $stage->is_active ? 'Pipeline stage activated.' : 'Pipeline stage deactivated.');
        }

        $this->pipeline->updateStage($pipelineStage, $data, $request->user());

        return back()->with('success', "Pipeline stage '{$pipelineStage->fresh()->name}' updated.");
    }

    public function storeTransition(StorePipelineStageTransitionRequest $request): RedirectResponse
    {
        $this->authorize('manage', PipelineStage::class);

        $allowed = $request->boolean('allowed');

        $this->pipeline->setTransition(
            $request->integer('from_stage_id'),
            $request->integer('to_stage_id'),
            $allowed,
            $request->user(),
        );

        return back()->with('success', $allowed ? 'Transition allowed.' : 'Transition removed.');
    }
}

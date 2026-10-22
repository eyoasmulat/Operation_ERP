<?php

namespace App\Services\Crm;

use App\Models\Opportunity;
use App\Models\OpportunityStageHistory;
use App\Models\PipelineStage;
use App\Models\PipelineStageTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpportunityPipelineService
{
    public function __construct(private readonly CrmAuditService $audit) {}

    public function recordInitialStage(Opportunity $opportunity, User $actor, ?string $note = null): void
    {
        OpportunityStageHistory::query()->create([
            'opportunity_id' => $opportunity->id,
            'from_stage_id' => null,
            'to_stage_id' => $opportunity->pipeline_stage_id,
            'changed_by' => $actor->id,
            'note' => $note ?? 'Opportunity opened',
        ]);
    }

    public function transition(Opportunity $opportunity, int $toStageId, User $actor, ?string $note = null): Opportunity
    {
        if ((int) $opportunity->pipeline_stage_id === $toStageId) {
            throw ValidationException::withMessages([
                'pipeline_stage_id' => 'The opportunity is already in that stage.',
            ]);
        }

        $allowed = PipelineStageTransition::query()
            ->where('from_stage_id', $opportunity->pipeline_stage_id)
            ->where('to_stage_id', $toStageId)
            ->exists();

        if (! $allowed) {
            throw ValidationException::withMessages([
                'pipeline_stage_id' => 'That stage transition is not allowed.',
            ]);
        }

        $toStage = PipelineStage::query()->findOrFail($toStageId);

        if ($toStage->is_lost && blank($opportunity->lost_reason)) {
            throw ValidationException::withMessages(['lost_reason' => 'Give a reason before marking an opportunity as lost.']);
        }

        return DB::transaction(function () use ($opportunity, $toStage, $actor, $note) {
            $fromId = $opportunity->pipeline_stage_id;

            $opportunity->pipeline_stage_id = $toStage->id;
            $opportunity->won_at = $toStage->is_won ? now() : null;
            $opportunity->lost_at = $toStage->is_lost ? now() : null;
            $opportunity->save();

            OpportunityStageHistory::query()->create([
                'opportunity_id' => $opportunity->id,
                'from_stage_id' => $fromId,
                'to_stage_id' => $toStage->id,
                'changed_by' => $actor->id,
                'note' => $note,
            ]);

            $this->audit->record($opportunity, 'stage_changed', $actor, [
                'from' => $fromId,
                'to' => $toStage->id,
            ]);

            return $opportunity->refresh();
        });
    }
}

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

    public function transition(Opportunity $opportunity, int $toStageId, User $actor, ?string $note = null, ?string $lostReason = null): Opportunity
    {
        return DB::transaction(function () use ($opportunity, $toStageId, $actor, $note, $lostReason) {
            $locked = Opportunity::query()->lockForUpdate()->findOrFail($opportunity->id);
            $fromStageId = (int) $locked->pipeline_stage_id;
            $fromStage = PipelineStage::query()->findOrFail($fromStageId);

            if ($fromStageId === $toStageId) {
                throw ValidationException::withMessages([
                    'pipeline_stage_id' => 'The opportunity is already in that stage.',
                ]);
            }

            $allowed = PipelineStageTransition::query()
                ->where('from_stage_id', $fromStageId)
                ->where('to_stage_id', $toStageId)
                ->exists();

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'pipeline_stage_id' => 'That stage transition is not allowed.',
                ]);
            }

            $toStage = PipelineStage::query()->findOrFail($toStageId);

            if (! $toStage->is_active) {
                throw ValidationException::withMessages([
                    'pipeline_stage_id' => 'Cannot move to an inactive stage.',
                ]);
            }

            $historyLostReason = null;

            if ($toStage->is_lost) {
                if (blank($lostReason)) {
                    throw ValidationException::withMessages(['lost_reason' => 'Give a reason before marking an opportunity as lost.']);
                }

                $locked->lost_reason = $lostReason;
                $historyLostReason = $lostReason;
            } else {
                // The previous reason belongs in history only when actually leaving a Lost stage;
                // a stale reason on a non-lost opportunity is discarded, not recorded.
                if ($fromStage->is_lost && filled($locked->lost_reason)) {
                    $historyLostReason = $locked->lost_reason;
                }
                $locked->lost_reason = null;
            }

            $locked->pipeline_stage_id = $toStage->id;
            $locked->won_at = $toStage->is_won ? now() : null;
            $locked->lost_at = $toStage->is_lost ? now() : null;
            $locked->save();

            OpportunityStageHistory::query()->create([
                'opportunity_id' => $locked->id,
                'from_stage_id' => $fromStageId,
                'to_stage_id' => $toStage->id,
                'changed_by' => $actor->id,
                'note' => $note,
                'lost_reason' => $historyLostReason,
            ]);

            $this->audit->record($locked, 'stage_changed', $actor, [
                'from' => $fromStageId,
                'to' => $toStage->id,
                'lost_reason' => $historyLostReason,
            ]);

            return $locked->refresh();
        });
    }
}

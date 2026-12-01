<?php

namespace App\Services\Crm;

use App\Models\Lookup;
use App\Models\Opportunity;
use App\Models\OpportunityStageHistory;
use App\Models\PipelineStage;
use App\Models\PipelineStageTransition;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpportunityPipelineService
{
    public function __construct(private readonly CrmAuditService $audit) {}

    public function recordInitialStage(Opportunity $opportunity, User $actor, ?string $note = null): void
    {
        if ($opportunity->probability === null && $opportunity->stage?->win_probability !== null) {
            $opportunity->update(['probability' => $opportunity->stage->win_probability]);
        }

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
        $notificationPayload = null;

        $updated = DB::transaction(function () use ($opportunity, $toStageId, $actor, $note, $lostReason, &$notificationPayload) {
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

            if ($toStage->is_won || $toStage->is_lost) {
                $locked->actual_close_date = now()->toDateString();
                $locked->opportunity_status = $toStage->is_won ? 'won' : 'lost';
                if ($toStage->is_won && $locked->organizational_unit_id === null) {
                    $locked->organizational_unit_id = app(CrmUnitResolver::class)->resolve(
                        $locked->assigned_to_id,
                        $locked->owner_id,
                        $actor->id,
                    );
                }
            } else {
                $locked->opportunity_status = 'open';
            }

            // Deal-level probability defaults to stage probability upon transition if stage probability is defined
            if ($toStage->win_probability !== null) {
                $locked->probability = $toStage->win_probability;
            }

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

            $followUps = app(FollowUpService::class);
            $followUps->scheduleFor($locked, 'stage_changed', $actor);
            if ($toStage->is_won) {
                $followUps->scheduleFor($locked, 'won', $actor);
            } elseif ($toStage->is_lost) {
                $followUps->scheduleFor($locked, 'lost', $actor);
            }

            if ($toStage->is_won || $toStage->is_lost) {
                $unitLeadUserId = $locked->organizationalUnit?->lead?->user_id;
                $recipientIds = array_values(array_unique(array_filter([
                    $locked->owner_id ? (int) $locked->owner_id : null,
                    $locked->assigned_to_id ? (int) $locked->assigned_to_id : null,
                    $unitLeadUserId ? (int) $unitLeadUserId : null,
                ], fn ($id) => $id !== null && $id !== (int) $actor->id)));

                if ($recipientIds !== []) {
                    $notificationPayload = [
                        'recipient_ids' => $recipientIds,
                        'event_key' => $toStage->is_won ? 'crm.opportunity.won' : 'crm.opportunity.lost',
                        'status_word' => $toStage->is_won ? 'Closed Won' : 'Closed Lost',
                        'reason_suffix' => $toStage->is_lost && filled($historyLostReason) ? " Reason: {$historyLostReason}" : '',
                    ];
                }
            }

            return $locked->refresh();
        });

        if ($notificationPayload !== null) {
            $recipients = User::query()->whereIn('id', $notificationPayload['recipient_ids'])->get();
            if ($recipients->isNotEmpty()) {
                $amount = number_format((float) $updated->estimated_amount, 2).' '.($updated->currency ?: 'ETB');
                app(NotificationDispatcher::class)->send(
                    eventKey: $notificationPayload['event_key'],
                    recipients: $recipients,
                    title: "Opportunity {$notificationPayload['status_word']}: {$updated->name} ({$updated->number})",
                    body: "{$actor->name} marked {$updated->number} ({$updated->name}, {$amount}) as {$notificationPayload['status_word']}.{$notificationPayload['reason_suffix']}",
                    url: "/crm/opportunities/{$updated->id}",
                    meta: ['opportunity_id' => $updated->id, 'number' => $updated->number, 'status' => $notificationPayload['status_word']],
                    subjectType: Opportunity::class,
                    subjectId: $updated->id,
                );
            }
        }

        return $updated;
    }

    /**
     * Creates a stage at the end of the current order. The unique slug constraint is the
     * final boundary against concurrent duplicate slugs.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createStage(array $attributes, User $actor): PipelineStage
    {
        try {
            return DB::transaction(function () use ($attributes, $actor) {
                $nextSort = (int) PipelineStage::query()->lockForUpdate()->orderByDesc('sort_order')->value('sort_order') + 1;

                if (empty($attributes['color'])) {
                    if (! empty($attributes['is_won'])) {
                        $attributes['color'] = 'emerald';
                    } elseif (! empty($attributes['is_lost'])) {
                        $attributes['color'] = 'rose';
                    } else {
                        $existing = PipelineStage::query()->orderBy('sort_order')->pluck('color')->all();
                        $found = null;
                        foreach (Lookup::COLOR_ROTATION as $color) {
                            if (! in_array($color, $existing, true)) {
                                $found = $color;
                                break;
                            }
                        }
                        $attributes['color'] = $found ?? Lookup::COLOR_ROTATION[count($existing) % count(Lookup::COLOR_ROTATION)];
                    }
                }

                $stage = PipelineStage::query()->create([
                    ...$attributes,
                    'sort_order' => $nextSort,
                ]);

                $this->audit->record($stage, 'created', $actor);

                return $stage;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'A stage with that slug already exists.']);
        }
    }

    /**
     * Updates an existing pipeline stage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateStage(PipelineStage $stage, array $attributes, User $actor): PipelineStage
    {
        return DB::transaction(function () use ($stage, $attributes, $actor) {
            $locked = PipelineStage::query()->lockForUpdate()->findOrFail($stage->getKey());

            if (isset($attributes['is_active']) && ! $attributes['is_active'] && $locked->is_active) {
                if (PipelineStage::query()
                    ->where('id', '!=', $locked->getKey())
                    ->where('is_active', true)
                    ->doesntExist()) {
                    throw ValidationException::withMessages([
                        'is_active' => 'Keep at least one active stage so opportunities can still be created.',
                    ]);
                }

                $openCount = $locked->opportunities()->whereNull('won_at')->whereNull('lost_at')->count();
                if ($openCount > 0) {
                    throw ValidationException::withMessages([
                        'is_active' => "Cannot deactivate stage '{$locked->name}' because it contains {$openCount} open opportunity/opportunities. Move them to another stage first.",
                    ]);
                }
            }

            if (isset($attributes['is_won']) && $attributes['is_won']) {
                $attributes['is_lost'] = false;
                if (! isset($attributes['win_probability'])) {
                    $attributes['win_probability'] = 100;
                }
            } elseif (isset($attributes['is_lost']) && $attributes['is_lost']) {
                $attributes['is_won'] = false;
                if (! isset($attributes['win_probability'])) {
                    $attributes['win_probability'] = 0;
                }
            }

            $locked->fill($attributes);
            $locked->save();

            $this->audit->record($locked, 'updated', $actor, $attributes);

            return $locked;
        });
    }

    /**
     * Applies a complete ordering in one transaction. The locked set is rechecked against the
     * submitted ids so a stale page cannot silently drop or duplicate a stage position.
     *
     * @param  array<int, int>  $orderedIds
     */
    public function reorderStages(array $orderedIds, User $actor): void
    {
        DB::transaction(function () use ($orderedIds, $actor) {
            $stages = PipelineStage::query()
                ->lockForUpdate()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            $current = $stages->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
            $given = collect($orderedIds)->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($current !== $given) {
                throw ValidationException::withMessages([
                    'stage_ids' => 'The stage list changed while you were editing. Reload the page and try again.',
                ]);
            }

            foreach (array_values($orderedIds) as $position => $id) {
                $stage = $stages[(int) $id];
                $sortOrder = $position + 1;

                if ($stage->sort_order === $sortOrder) {
                    continue;
                }

                $stage->sort_order = $sortOrder;
                $stage->save();

                $this->audit->record($stage, 'updated', $actor, ['sort_order' => $sortOrder]);
            }
        });
    }

    /**
     * Activates or deactivates a stage. Deactivating the last active stage is refused so the
     * pipeline never loses the stage that opportunity creation defaults to.
     */
    public function setStageActive(PipelineStage $stage, bool $active, User $actor): PipelineStage
    {
        return DB::transaction(function () use ($stage, $active, $actor) {
            $locked = PipelineStage::query()->lockForUpdate()->findOrFail($stage->getKey());

            if ($locked->is_active === $active) {
                return $locked;
            }

            if (! $active) {
                if (PipelineStage::query()
                    ->where('id', '!=', $locked->getKey())
                    ->where('is_active', true)
                    ->doesntExist()) {
                    throw ValidationException::withMessages([
                        'is_active' => 'Keep at least one active stage so opportunities can still be created.',
                    ]);
                }

                $openCount = $locked->opportunities()->whereNull('won_at')->whereNull('lost_at')->count();
                if ($openCount > 0) {
                    throw ValidationException::withMessages([
                        'is_active' => "Cannot deactivate stage '{$locked->name}' because it contains {$openCount} open opportunity/opportunities. Move them to another stage first.",
                    ]);
                }
            }

            $locked->is_active = $active;
            $locked->save();

            $this->audit->record($locked, 'updated', $actor, ['is_active' => $active]);

            return $locked;
        });
    }

    /**
     * Applies the requested end state for one from-to pair. Creating a pair that a concurrent
     * request already created is treated as success (the unique pair constraint holds the
     * state), and removing an absent pair is a no-op.
     */
    public function setTransition(int $fromStageId, int $toStageId, bool $allowed, User $actor): void
    {
        if ($fromStageId === $toStageId) {
            throw ValidationException::withMessages(['to_stage_id' => 'A stage cannot transition to itself.']);
        }

        $fromStage = PipelineStage::query()->findOrFail($fromStageId);
        PipelineStage::query()->findOrFail($toStageId);

        if (! $allowed) {
            DB::transaction(function () use ($fromStage, $toStageId, $actor) {
                $removed = PipelineStageTransition::query()
                    ->where('from_stage_id', $fromStage->getKey())
                    ->where('to_stage_id', $toStageId)
                    ->delete();

                if ($removed === 0) {
                    return;
                }

                $this->audit->record($fromStage, 'transitions_updated', $actor, [
                    'action' => 'removed',
                    'from_stage_id' => $fromStage->getKey(),
                    'to_stage_id' => $toStageId,
                ]);
            });

            return;
        }

        $exists = PipelineStageTransition::query()
            ->where('from_stage_id', $fromStage->getKey())
            ->where('to_stage_id', $toStageId)
            ->exists();

        if ($exists) {
            return;
        }

        try {
            DB::transaction(function () use ($fromStage, $toStageId, $actor) {
                PipelineStageTransition::query()->create([
                    'from_stage_id' => $fromStage->getKey(),
                    'to_stage_id' => $toStageId,
                ]);

                $this->audit->record($fromStage, 'transitions_updated', $actor, [
                    'action' => 'added',
                    'from_stage_id' => $fromStage->getKey(),
                    'to_stage_id' => $toStageId,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent request added the same pair; the requested state already holds.
        }
    }
}

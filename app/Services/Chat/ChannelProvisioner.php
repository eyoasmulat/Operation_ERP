<?php

namespace App\Services\Chat;

use App\Authorization\AccessResolver;
use App\Models\Conversation;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Projects\ProjectAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes sure the channels a person belongs to exist: one per organizational unit and one per project.
 * It only creates the channel row. WHO may open it is never stored here; ChatAccess answers that from
 * unit and project membership every time, so removing someone from a project removes their access.
 */
final class ChannelProvisioner
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $projects,
        private readonly ChatAccess $chat,
        private readonly AuditTrail $audit,
    ) {}

    public function ensureFor(User $user): void
    {
        if (! $this->chat->canUse($user)) {
            return;
        }

        $userId = (int) $user->getKey();
        $units = $this->resolver->unitIdsOf($user);

        if ($units !== []) {
            foreach (OrganizationalUnit::query()->whereIn('id', $units)->get(['id', 'name']) as $unit) {
                $this->channel(['organizational_unit_id' => $unit->id], (string) $unit->name);
            }
        }

        $candidates = Project::query()
            ->whereNull('archived_at')
            ->where(function ($q) use ($userId, $units): void {
                $q->where('owner_user_id', $userId)
                    ->orWhere('lead_user_id', $userId)
                    ->orWhereIn('id', DB::table('project_members')->where('user_id', $userId)->select('project_id'))
                    ->orWhereIn('id', DB::table('project_organizations')
                        ->whereIn('organizational_unit_id', $units === [] ? [0] : $units)
                        ->select('project_id'));
            })
            ->limit(300)
            ->get();

        foreach ($candidates as $project) {
            if ($this->projects->canView($user, $project) && $this->projects->canContribute($user, $project)) {
                $this->channel(['project_id' => $project->id], (string) $project->name);
            }
        }
    }

    /**
     * Projects and units this person may attach a new channel to (access + no active channel yet).
     *
     * @return array{projects: list<array{id: int, name: string}>, units: list<array{id: int, name: string}>}
     */
    public function optionsForCreate(User $actor): array
    {
        $userId = (int) $actor->getKey();
        $units = $this->resolver->unitIdsOf($actor);

        $takenProjectIds = Conversation::query()
            ->where('type', Conversation::TYPE_CHANNEL)
            ->whereNotNull('project_id')
            ->whereNull('archived_at')
            ->pluck('project_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $takenUnitIds = Conversation::query()
            ->where('type', Conversation::TYPE_CHANNEL)
            ->whereNotNull('organizational_unit_id')
            ->whereNull('archived_at')
            ->pluck('organizational_unit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $projectRows = Project::query()
            ->whereNull('archived_at')
            ->where(function ($q) use ($userId, $units): void {
                $q->where('owner_user_id', $userId)
                    ->orWhere('lead_user_id', $userId)
                    ->orWhereIn('id', DB::table('project_members')->where('user_id', $userId)->select('project_id'))
                    ->orWhereIn('id', DB::table('project_organizations')
                        ->whereIn('organizational_unit_id', $units === [] ? [0] : $units)
                        ->select('project_id'));
            })
            ->when($takenProjectIds !== [], fn ($q) => $q->whereNotIn('id', $takenProjectIds))
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name'])
            ->filter(fn (Project $project) => $this->projects->canView($actor, $project) && $this->projects->canContribute($actor, $project))
            ->map(fn (Project $project) => ['id' => (int) $project->id, 'name' => (string) $project->name])
            ->values()
            ->all();

        $unitRows = $units === []
            ? []
            : OrganizationalUnit::query()
                ->whereIn('id', $units)
                ->when($takenUnitIds !== [], fn ($q) => $q->whereNotIn('id', $takenUnitIds))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (OrganizationalUnit $unit) => ['id' => (int) $unit->id, 'name' => (string) $unit->name])
                ->values()
                ->all();

        return ['projects' => $projectRows, 'units' => $unitRows];
    }

    /**
     * Manual channel create (chat.manage). Exactly one of project or unit; the creator must already
     * be allowed to open that project's/unit's chat space.
     */
    public function createManual(User $actor, string $name, ?int $projectId, ?int $unitId): Conversation
    {
        if (($projectId === null) === ($unitId === null)) {
            throw ValidationException::withMessages([
                'project_id' => 'Pick either a project or a unit for the channel.',
            ]);
        }

        $name = mb_substr(trim($name), 0, 120);

        if ($projectId !== null) {
            $project = Project::query()->whereKey($projectId)->whereNull('archived_at')->first();

            if ($project === null) {
                throw ValidationException::withMessages(['project_id' => 'That project was not found.']);
            }

            if (! $this->projects->canView($actor, $project) || ! $this->projects->canContribute($actor, $project)) {
                throw ValidationException::withMessages([
                    'project_id' => 'You can only create a channel for a project you work on.',
                ]);
            }

            $existing = Conversation::query()
                ->where('type', Conversation::TYPE_CHANNEL)
                ->where('project_id', $project->id)
                ->whereNull('archived_at')
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'project_id' => 'That project already has an active channel.',
                ]);
            }

            $channel = Conversation::query()->create([
                'type' => Conversation::TYPE_CHANNEL,
                'name' => $name !== '' ? $name : (string) $project->name,
                'project_id' => $project->id,
                'created_by' => $actor->getKey(),
            ]);
        } else {
            $unit = OrganizationalUnit::query()->whereKey($unitId)->first();

            if ($unit === null) {
                throw ValidationException::withMessages([
                    'organizational_unit_id' => 'That unit was not found.',
                ]);
            }

            if (! in_array((int) $unit->id, $this->resolver->unitIdsOf($actor), true)) {
                throw ValidationException::withMessages([
                    'organizational_unit_id' => 'You can only create a channel for a unit you belong to.',
                ]);
            }

            $existing = Conversation::query()
                ->where('type', Conversation::TYPE_CHANNEL)
                ->where('organizational_unit_id', $unit->id)
                ->whereNull('archived_at')
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'organizational_unit_id' => 'That unit already has an active channel.',
                ]);
            }

            $channel = Conversation::query()->create([
                'type' => Conversation::TYPE_CHANNEL,
                'name' => $name !== '' ? $name : (string) $unit->name,
                'organizational_unit_id' => $unit->id,
                'created_by' => $actor->getKey(),
            ]);
        }

        $this->audit->record('chat.channel_created', $channel, null, [
            'name' => $channel->name,
            'project_id' => $channel->project_id,
            'organizational_unit_id' => $channel->organizational_unit_id,
        ], null, $actor);

        return $channel;
    }

    /** @param  array<string, int>  $key */
    private function channel(array $key, string $name): void
    {
        if (Conversation::query()->where($key)->exists()) {
            return;
        }

        try {
            Conversation::query()->create($key + [
                'type' => Conversation::TYPE_CHANNEL,
                'name' => mb_substr($name, 0, 120),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Someone else created it a moment ago. That is fine.
        }
    }
}

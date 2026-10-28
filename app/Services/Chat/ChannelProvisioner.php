<?php

namespace App\Services\Chat;

use App\Authorization\AccessResolver;
use App\Models\Conversation;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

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

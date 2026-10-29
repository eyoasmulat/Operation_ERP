<?php

namespace App\Services\Chat;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Projects\ProjectAccess;

/** People who can be mentioned in a conversation. Everyone returned can really open it. */
final class ChatMembers
{
    public function __construct(
        private readonly ChatAccess $access,
        private readonly ProjectAccess $projects,
    ) {}

    /** @return list<array{id: int, name: string}> */
    public function suggest(Conversation $conversation, User $me, string $term, int $limit = 8): array
    {
        $ids = array_values(array_diff($this->candidateIds($conversation), [(int) $me->getKey()]));

        if ($ids === []) {
            return [];
        }

        $term = mb_strtolower(trim($term));
        $query = User::query()->whereIn('id', $ids);

        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->whereRaw("LOWER(name) LIKE ? ESCAPE '\\'", [$like]);
        }

        return $query->orderBy('name')->limit(40)->get(['id', 'name'])
            ->filter(fn (User $user) => $this->access->canView($user, $conversation))
            ->take($limit)
            ->map(fn (User $user) => ['id' => (int) $user->id, 'name' => (string) $user->name])
            ->values()
            ->all();
    }

    /** @return list<int> */
    private function candidateIds(Conversation $conversation): array
    {
        if ($conversation->type === Conversation::TYPE_DIRECT) {
            return $conversation->participants()->whereNull('left_at')->pluck('user_id')
                ->map(fn ($id) => (int) $id)->all();
        }

        if ($conversation->organizational_unit_id !== null) {
            return $this->projects->userIdsInUnits([(int) $conversation->organizational_unit_id]);
        }

        $project = $conversation->project;

        if ($project === null) {
            return [];
        }

        $units = $project->participatingOrganizations()->pluck('organizational_unit_id')
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        return collect([$project->owner_user_id, $project->lead_user_id])
            ->merge($project->members()->pluck('user_id'))
            ->merge($this->projects->userIdsInUnits($units))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}

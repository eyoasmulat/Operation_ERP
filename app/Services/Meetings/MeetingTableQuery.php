<?php

namespace App\Services\Meetings;

use App\Models\Meeting;
use App\Models\Task;
use App\Models\User;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class MeetingTableQuery
{
    /**
     * @return Builder<Meeting>
     */
    public function baseQuery(User $user): Builder
    {
        return Meeting::query()
            ->visibleTo($user)
            ->with([
                'organizationalUnit:id,name',
                'project:id,project_number,name',
                'organizer:id,name',
                'creator:id,name',
                'lead:id,number,first_name,last_name,company_name',
                'organization:id,name',
                'customer:id,organization_id,contact_id,number,party_type',
                'customer.organization:id,name',
                'participants.user:id,name',
            ])
            ->withCount(['participants', 'actionItems'])
            ->orderByDesc('meetings.id');
    }

    /**
     * @param  Builder<Meeting>  $query
     * @param  array{
     *     status?: ?string,
     *     project?: ?int,
     *     unit?: ?int,
     *     task?: ?int,
     *     mine?: bool,
     *     month?: ?string
     * }  $filters
     * @return Builder<Meeting>
     */
    public function applyFilters(Builder $query, array $filters, User $user): Builder
    {
        if (! empty($filters['status'])) {
            $query->where('meetings.status', $filters['status']);
        }

        $projectId = ! empty($filters['project']) ? (int) $filters['project'] : null;
        $taskId = ! empty($filters['task']) ? (int) $filters['task'] : null;

        if ($taskId !== null && $projectId === null) {
            $task = Task::query()->find($taskId);
            if ($task?->project_id !== null) {
                $projectId = (int) $task->project_id;
            }
        }

        if ($projectId !== null) {
            $query->where('meetings.project_id', $projectId);
        }

        if (! empty($filters['unit'])) {
            $query->where('meetings.organizational_unit_id', $filters['unit']);
        }

        if ($taskId !== null) {
            $query->whereHas('actionItems', fn (Builder $a) => $a->where('task_id', $taskId));
        }

        if (! empty($filters['mine'])) {
            $query->where(fn (Builder $w) => $w
                ->where('meetings.organizer_user_id', $user->id)
                ->orWhereHas('participants', fn (Builder $p) => $p->where('user_id', $user->id)));
        }

        if (! empty($filters['month']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $filters['month'])) {
            $first = Carbon::parse($filters['month'].'-01');
            $from = $first->copy()->startOfWeek(Carbon::SUNDAY)->toDateString();
            $to = $first->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY)->toDateString();

            $query->where('meetings.starts_at', '>=', $from.' 00:00:00')
                ->where('meetings.starts_at', '<=', $to.' 23:59:59');
        }

        return $query;
    }

    /**
     * @param  Builder<Meeting>  $query
     * @return Builder<Meeting>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(meetings.title) LIKE ?', [$like])
                ->orWhereRaw('LOWER(meetings.meeting_number) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Meeting>  $query
     * @return Builder<Meeting>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new Meeting;

        return DataTableOrder::apply(
            query: $query,
            column: $column,
            direction: $direction,
            allowedColumns: [
                'id' => 'meetings.id',
                'meeting_number' => 'meetings.meeting_number',
                'title' => 'meetings.title',
                'status' => 'meetings.status',
                'starts_at' => 'meetings.starts_at',
                'ends_at' => 'meetings.ends_at',
                'created_at' => 'meetings.created_at',
            ],
            defaultColumn: 'meetings.starts_at',
            defaultDirection: 'desc',
            qualify: fn (string $col) => $model->qualifyColumn($col),
        );
    }
}

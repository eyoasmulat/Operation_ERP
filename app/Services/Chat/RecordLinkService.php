<?php

namespace App\Services\Chat;

use App\Models\Message;
use App\Models\MessageLink;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Links from chat messages to records.
 *
 *  - Only whitelisted record types can be linked.
 *  - At send time the SENDER must be allowed to view each record (the record's own policy decides).
 *  - At read time every VIEWER is checked again. Someone who cannot see the record gets a
 *    placeholder with no id, type, number or title, so a link in a shared channel never leaks it.
 *  - Missing records and forbidden records give the same error, so ids cannot be probed.
 */
final class RecordLinkService
{
    public const MAX_PER_MESSAGE = 5;

    /** short key => model class. Documents are intentionally not here yet (access is per document). */
    public const TYPES = [
        'task' => Task::class,
        'ticket' => Ticket::class,
        'project' => Project::class,
    ];

    /**
     * Validate what the sender asked to link. Call BEFORE creating the message.
     *
     * @param  list<array{type?: mixed, id?: mixed}>  $requested
     * @return list<array{type: string, record: Model}>
     *
     * @throws ValidationException
     */
    public function prepare(User $sender, array $requested): array
    {
        $gate = Gate::forUser($sender);
        $prepared = [];

        foreach ($requested as $item) {
            $type = is_string($item['type'] ?? null) ? $item['type'] : '';
            $id = (int) ($item['id'] ?? 0);
            $class = self::TYPES[$type] ?? null;

            $record = ($class !== null && $id > 0) ? $class::query()->find($id) : null;

            if ($record === null || ! $gate->allows('view', $record)) {
                throw ValidationException::withMessages([
                    'links' => 'One of the linked records could not be found, or you are not allowed to link it.',
                ]);
            }

            $prepared["{$type}:{$id}"] = ['type' => $type, 'record' => $record];
        }

        return array_values($prepared);
    }

    /** @param  list<array{type: string, record: Model}>  $prepared */
    public function store(Message $message, array $prepared): void
    {
        foreach ($prepared as $item) {
            MessageLink::query()->firstOrCreate([
                'message_id' => $message->getKey(),
                'linkable_type' => $item['type'],
                'linkable_id' => $item['record']->getKey(),
            ]);
        }
    }

    /**
     * What each viewer may see for the links of these messages (expects the `links` relation loaded).
     *
     * @param  Collection<int, Message>  $messages
     * @return array<int, list<array<string, mixed>>> message id => cards or placeholders
     */
    public function resolveFor(Collection $messages, User $viewer): array
    {
        $links = $messages->flatMap(fn (Message $m) => $m->links);

        if ($links->isEmpty()) {
            return [];
        }

        $records = [];
        foreach ($links->groupBy('linkable_type') as $type => $group) {
            $class = self::TYPES[$type] ?? null;

            if ($class !== null) {
                $records[$type] = $class::query()
                    ->whereIn('id', $group->pluck('linkable_id')->unique()->all())
                    ->get()
                    ->keyBy(fn (Model $record) => (int) $record->getKey());
            }
        }

        $gate = Gate::forUser($viewer);
        $allowed = [];
        $result = [];

        foreach ($messages as $message) {
            $result[$message->id] = $message->links->map(function (MessageLink $link) use ($records, $gate, &$allowed): array {
                $record = $records[$link->linkable_type][(int) $link->linkable_id] ?? null;
                $key = $link->linkable_type.':'.$link->linkable_id;

                if ($record !== null) {
                    $allowed[$key] ??= $gate->allows('view', $record);
                }

                if ($record === null || ! $allowed[$key]) {
                    return ['id' => $link->id, 'available' => false, 'label' => 'A record you do not have access to'];
                }

                return ['id' => $link->id, 'available' => true] + $this->card($link->linkable_type, $record);
            })->values()->all();
        }

        return $result;
    }

    /** @return array{type: string, number: ?string, title: string, status: ?string, url: string} */
    private function card(string $type, Model $record): array
    {
        return match ($type) {
            'task' => [
                'type' => 'task',
                'number' => $record->task_number,
                'title' => (string) $record->title,
                'status' => $record->status,
                'url' => route('tasks.show', $record->getKey(), false),
            ],
            'ticket' => [
                'type' => 'ticket',
                'number' => $record->ticket_number,
                'title' => (string) $record->title,
                'status' => $record->status,
                'url' => route('tickets.show', $record->getKey(), false),
            ],
            default => [
                'type' => 'project',
                'number' => $record->project_number,
                'title' => (string) $record->name,
                'status' => $record->status,
                'url' => route('projects.show', $record->getKey(), false),
            ],
        };
    }
}

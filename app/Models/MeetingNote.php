<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Services\Meetings\MeetingNoteAccess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['meeting_id', 'author_user_id', 'title', 'body'])]
class MeetingNote extends Model implements AccessControlled
{
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /**
     * Notes the user may see: their own, plus whatever the data scope of meeting_notes.view adds,
     * and only inside meetings the user can see.
     *
     * @param  Builder<MeetingNote>  $query
     * @return Builder<MeetingNote>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return app(MeetingNoteAccess::class)->constrain($query, $user);
    }

    public function accessOwnerUserId(): ?int
    {
        return $this->author_user_id === null ? null : (int) $this->author_user_id;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        $unit = $this->meeting?->organizational_unit_id;

        return $unit === null ? null : (int) $unit;
    }

    public function accessScopes(): array
    {
        $id = $this->meeting_id === null ? null : (int) $this->meeting_id;
        $project = $this->meeting?->project_id;

        return [
            'meeting' => $id,
            'meeting_participant' => $id,
            'meeting_project_manager' => $project === null ? null : (int) $project,
        ];
    }

    public static function accessColumns(): array
    {
        return ['owner' => 'author_user_id'];
    }
}

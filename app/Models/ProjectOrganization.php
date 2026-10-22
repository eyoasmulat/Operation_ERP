<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'organizational_unit_id', 'role', 'added_by'])]
class ProjectOrganization extends Model
{
    public const OWNER = 'owner';

    public const PARTICIPANT = 'participant';

    public const OBSERVER = 'observer';

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}

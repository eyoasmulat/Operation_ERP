<?php

namespace App\Models\Concerns;

use App\Authorization\ScopedByAccess;
use App\Models\OrganizationalUnit;
use App\Services\Crm\CrmUnitResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Makes a CRM model work with AccessResolver / Reach.
 *
 * Reach rules a user can get on a CRM record:
 *  - their role's data scope: own (owner column), unit (organizational_unit_id),
 *    unit_tree (organizational_unit_id + descendants), or all,
 *  - the implicit assignee scope: records assigned to them (record ids, like tasks),
 *  - explicit grants, denials and shares (handled by the resolver).
 *
 * Override crmOwnerColumn() / crmAssigneeColumn() / crmAssigneeScopeType() on models that differ.
 */
trait HasCrmAccess
{
    use ScopedByAccess;

    public static function bootHasCrmAccess(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('organizational_unit_id') !== null) {
                return;
            }

            $assigneeColumn = static::crmAssigneeColumn();
            $ownerColumn = static::crmOwnerColumn();

            $assigneeId = $assigneeColumn !== null ? $model->getAttribute($assigneeColumn) : null;
            $ownerId = $model->getAttribute($ownerColumn);
            $actorId = Auth::id();

            $resolved = app(CrmUnitResolver::class)->resolve(
                $assigneeId !== null ? (int) $assigneeId : null,
                $ownerId !== null ? (int) $ownerId : null,
                $actorId !== null ? (int) $actorId : null,
            );

            if ($resolved !== null) {
                $model->setAttribute('organizational_unit_id', $resolved);
            }
        });
    }

    public static function crmOwnerColumn(): string
    {
        return 'owner_id';
    }

    public static function crmAssigneeColumn(): ?string
    {
        return 'assigned_to_id';
    }

    /** Scope type registered in CrmServiceProvider, or null when the model has no assignee. */
    public static function crmAssigneeScopeType(): ?string
    {
        return null;
    }

    /**
     * @return BelongsTo<OrganizationalUnit, $this>
     */
    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id')->withTrashed();
    }

    public function accessOwnerUserId(): ?int
    {
        $value = $this->getAttribute(static::crmOwnerColumn());

        return $value === null ? null : (int) $value;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        $value = $this->getAttribute('organizational_unit_id');

        return $value === null ? null : (int) $value;
    }

    public function accessScopes(): array
    {
        $type = static::crmAssigneeScopeType();

        if ($type === null || static::crmAssigneeColumn() === null) {
            return [];
        }

        $id = $this->getKey();

        return [$type => $id === null ? null : (int) $id];
    }

    public static function accessColumns(): array
    {
        $columns = [
            'owner' => static::crmOwnerColumn(),
            'unit' => 'organizational_unit_id',
        ];
        $type = static::crmAssigneeScopeType();

        if ($type !== null && static::crmAssigneeColumn() !== null) {
            $columns['scopes'] = [$type => 'id'];
        }

        return $columns;
    }
}

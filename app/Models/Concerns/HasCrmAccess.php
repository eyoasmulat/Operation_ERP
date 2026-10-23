<?php

namespace App\Models\Concerns;

use App\Authorization\ScopedByAccess;

/**
 * Makes a CRM model work with AccessResolver / Reach.
 *
 * Reach rules a user can get on a CRM record:
 *  - their role's data scope: own (owner column) or all,
 *  - the implicit assignee scope: records assigned to them (record ids, like tasks),
 *  - explicit grants, denials and shares (handled by the resolver).
 * CRM tables have no organizational_unit_id, so unit-scoped roles reach nothing extra yet.
 *
 * Override crmOwnerColumn() / crmAssigneeColumn() / crmAssigneeScopeType() on models that differ.
 */
trait HasCrmAccess
{
    use ScopedByAccess;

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

    public function accessOwnerUserId(): ?int
    {
        $value = $this->getAttribute(static::crmOwnerColumn());

        return $value === null ? null : (int) $value;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        return null;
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
        $columns = ['owner' => static::crmOwnerColumn()];
        $type = static::crmAssigneeScopeType();

        if ($type !== null && static::crmAssigneeColumn() !== null) {
            $columns['scopes'] = [$type => 'id'];
        }

        return $columns;
    }
}

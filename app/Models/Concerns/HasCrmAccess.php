<?php

namespace App\Models\Concerns;

use App\Authorization\ScopedByAccess;

/**
 * Makes a CRM model work with AccessResolver / Reach.
 *
 * Reach rules a user can get on a CRM record:
 *  - their role's data scope: own (owner column) or all,
 *  - the implicit "crm_assignee" scope: records assigned to them,
 *  - explicit grants, denials and shares (handled by the resolver).
 * CRM tables have no organizational_unit_id, so unit-scoped roles reach nothing extra yet.
 *
 * Override crmOwnerColumn() / crmAssigneeColumn() on models that differ.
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
        $column = static::crmAssigneeColumn();

        if ($column === null) {
            return [];
        }

        $value = $this->getAttribute($column);

        return ['crm_assignee' => $value === null ? null : (int) $value];
    }

    public static function accessColumns(): array
    {
        $columns = ['owner' => static::crmOwnerColumn()];

        if (($assignee = static::crmAssigneeColumn()) !== null) {
            $columns['scopes'] = ['crm_assignee' => $assignee];
        }

        return $columns;
    }
}

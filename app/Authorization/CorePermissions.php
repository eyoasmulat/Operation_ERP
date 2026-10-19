<?php

namespace App\Authorization;


final class CorePermissions
{
    public static function register(PermissionRegistry $registry): void
    {
        $registry->module('accounts', [
            'view' => 'View login accounts and their status',
            'create' => 'Create login accounts and send invitations',
            'deactivate' => 'Deactivate and reactivate login accounts',
        ]);

        $registry->module('roles', [
            'view' => 'View roles and their permissions',
            'create' => 'Create and duplicate roles',
            'update' => 'Edit, activate and deactivate roles',
            'manage_permissions' => ['description' => 'Add or remove permissions on roles', 'critical' => true],
            'assign' => ['description' => 'Assign roles to users', 'critical' => true],
        ]);

        $registry->module('access_grants', [
            'view' => 'View direct, temporary and denied permissions',
            'manage' => ['description' => 'Grant, deny and revoke direct and temporary permissions', 'critical' => true],
        ]);

        $registry->module('access_sharing', [
            'manage' => 'Configure cross-department access and share individual records',
        ]);

        $registry->module('employees', [
            'view' => 'View employee records',
            'view_sensitive' => ['description' => 'View sensitive HR fields', 'sensitive' => true],
            'update_sensitive' => ['description' => 'Edit sensitive HR fields', 'sensitive' => true],
            'create' => 'Create employee records',
            'update' => 'Edit employee records',
            'delete' => 'Archive employee records',
            'export' => 'Export employee records',
        ]);

        $registry->module('organizational_units', [
            'view' => 'View the organizational structure',
            'create' => 'Create organizational units',
            'update' => 'Edit and reorganize organizational units',
            'deactivate' => 'Deactivate organizational units',
        ]);

        $registry->module('system_settings', [
            'view' => 'View system configuration',
            'update' => 'Change system configuration',
        ]);
    }
}

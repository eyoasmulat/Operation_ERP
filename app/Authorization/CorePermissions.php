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
            'onboard' => 'Start, run and complete employee onboarding',
            'offboard' => 'Start, run and complete employee offboarding (completing it deactivates the login)',
            'manage_lifecycle_templates' => 'Create, edit and deactivate onboarding and offboarding checklist templates',
            'manage_settings' => 'Manage employee checklist templates and employee configuration',
            'view_departure_reason' => ['description' => 'View and record the reason an employee left', 'sensitive' => true],
            'manage_training' => 'Add and remove employee training and qualification records',
            'view_documents' => ['description' => 'View and download employment documents', 'sensitive' => true],
            'manage_documents' => ['description' => 'Upload and remove employment documents', 'sensitive' => true],
        ]);

        $registry->module('organizational_units', [
            'view' => 'View the organizational structure',
            'create' => 'Create organizational units',
            'update' => 'Edit and reorganize organizational units',
            'deactivate' => 'Deactivate organizational units',
        ]);

        $registry->module('own_organizational_units', [
            'view' => "View only organizational units in the user's led hierarchy",
            'create' => "Create units under a unit in the user's led hierarchy",
            'update' => "Edit units below the user's led units, not the led units themselves",
        ]);

        $registry->module('own_employees', [
            'view' => "View employees in the user's led unit hierarchy",
        ]);

        $registry->module('own_roles', [
            'view' => "View roles owned by units in the user's led hierarchy",
            'create' => "Create and manage roles within the user's permission pool and led hierarchy",
            'assign' => "Assign roles within the user's led hierarchy",
        ]);

        $registry->module('system_settings', [
            'view' => 'View system configuration',
            'update' => 'Change system configuration',
        ]);

        $registry->module('notifications', [
            'manage' => 'Configure which operational notifications are on and who receives them',
        ]);

        // Register Inventory Permissions
        InventoryPermissions::register($registry);
    }
}

<?php

namespace App\Authorization;

/**
 * Inventory Module Permissions
 *
 * To register these permissions, add this to CorePermissions::register():
 * InventoryPermissions::register($registry);
 */
final class InventoryPermissions
{
    public static function register(PermissionRegistry $registry): void
    {
        $registry->module('inventory', [
            'items_view' => 'View inventory items',
            'items_create' => 'Create inventory items',
            'items_edit' => 'Edit inventory items and record stock movements',
            'items_archive' => 'Delete inventory items',
            'categories_view' => 'View inventory categories',
            'categories_manage' => 'Create, edit and delete inventory categories',
            'warehouses_view' => 'View warehouses',
            'warehouses_manage' => 'Create and edit warehouses',
            'requests_view' => 'View material requests',
            'requests_create' => 'Create material requests',
            'requests_approve' => 'Approve or reject material requests',
            'requests_issue' => 'Issue approved material requests',
            'transfers_view' => 'View stock transfers',
            'transfers_create' => 'Create stock transfers',
            'transfers_dispatch' => 'Dispatch stock transfers',
            'transfers_receive' => 'Receive stock transfers',
            'assignments_view' => 'View item assignments',
            'assignments_manage' => 'Assign and return inventory items',
            'maintenance_view' => 'View maintenance records',
            'maintenance_manage' => 'Create, start, complete and cancel maintenance records',
        ]);
    }
}

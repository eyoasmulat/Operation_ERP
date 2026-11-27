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
        // Items & Catalog
        $registry->module('inventory_items', [
            'view' => 'View inventory items and catalog',
            'create' => 'Create new inventory items',
            'edit' => 'Edit inventory item details',
            'delete' => 'Delete inventory items',
        ]);

        $registry->module('inventory_catalog', [
            'manage' => 'Manage item types, categories, and units',
        ]);

        // Stock Operations
        $registry->module('inventory_stock', [
            'view' => 'View stock levels and movements',
            'receive' => 'Receive goods into warehouse',
            'issue' => 'Issue stock to employees or projects',
            'transfer' => 'Transfer stock between warehouses',
            'adjust' => 'Adjust stock quantities',
        ]);

        // Goods Receipts
        $registry->module('inventory_grn', [
            'create' => 'Create goods receipt notes',
            'post' => ['description' => 'Post goods receipts to stock ledger', 'critical' => true],
        ]);

        // Material Requests
        $registry->module('inventory_requests', [
            'view' => 'View material requests',
            'create' => 'Create material requests',
            'approve' => ['description' => 'Approve or reject material requests', 'critical' => true],
            'issue' => 'Issue approved material requests',
        ]);

        // Stock Transfers
        $registry->module('inventory_transfers', [
            'create' => 'Create inter-warehouse transfers',
            'dispatch' => 'Dispatch transfers from source warehouse',
            'receive' => 'Receive transfers at destination warehouse',
        ]);

        // Physical Stocktakes
        $registry->module('inventory_stocktake', [
            'create' => 'Initiate physical stocktake counts',
            'record' => 'Record physical count quantities',
            'approve' => ['description' => 'Approve stocktake variances and post adjustments', 'critical' => true],
        ]);

        // Serial Numbers
        $registry->module('inventory_serials', [
            'view' => 'View serial number registry',
            'manage' => 'Register, assign, and dispose serial numbers',
        ]);

        // Batches & Expiry
        $registry->module('inventory_batches', [
            'view' => 'View batch numbers and expiry tracking',
            'manage' => 'Manage batch lifecycle',
        ]);

        // Warehouses
        $registry->module('inventory_warehouses', [
            'view' => 'View warehouses and locations',
            'manage' => 'Create and edit warehouses and storage locations',
        ]);

        // IT Assets
        $registry->module('inventory_assets', [
            'view' => 'View IT asset registry',
            'create' => 'Register new IT assets',
            'edit' => 'Edit asset details and specifications',
            'delete' => 'Delete asset records',
            'assign' => 'Assign assets to employees',
            'return' => 'Process asset returns',
            'dispose' => ['description' => 'Approve asset disposal and retirement', 'critical' => true],
        ]);

        // Asset Maintenance
        $registry->module('inventory_maintenance', [
            'view' => 'View maintenance records',
            'create' => 'Create maintenance requests',
            'manage' => 'Assign technicians and complete maintenance work',
            'approve_cost' => ['description' => 'Approve maintenance costs above threshold', 'critical' => true],
        ]);

        // Warranties
        $registry->module('inventory_warranties', [
            'view' => 'View warranty information',
            'manage' => 'Create and update warranty records',
        ]);

        // Software Licenses
        $registry->module('inventory_licenses', [
            'view' => 'View software licenses and assignments',
            'manage' => 'Create, edit, and manage software licenses',
            'view_keys' => ['description' => 'View decrypted license keys', 'sensitive' => true],
            'assign' => 'Assign license seats to employees or assets',
            'revoke' => 'Revoke license seat assignments',
        ]);

        // Reports & Analytics
        $registry->module('inventory_reports', [
            'view' => 'View inventory reports',
            'export' => 'Export reports to Excel, PDF, and CSV',
            'dashboard' => 'View inventory dashboard and analytics',
        ]);
    }
}

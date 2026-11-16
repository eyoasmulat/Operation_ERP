<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // 1. Ensure all Section 8.1 Ticket Types exist (idempotent).
        $types = [
            ['code' => 'TECH_PROBLEM', 'name' => 'Technical problem', 'kind' => 'issue', 'description' => 'System, infrastructure, or technical malfunction.'],
            ['code' => 'CHG_REQ', 'name' => 'Change request', 'kind' => 'request', 'description' => 'Controlled change to process, configuration, or deliverable.'],
            ['code' => 'PROC_IMP', 'name' => 'Process improvement', 'kind' => 'request', 'description' => 'Operational workflow or efficiency enhancement.'],
            ['code' => 'CLIENT_ISSUE', 'name' => 'Client issue', 'kind' => 'issue', 'description' => 'Customer-reported problem requiring investigation and resolution.'],
        ];

        foreach ($types as $type) {
            DB::table('ticket_types')->updateOrInsert(
                ['code' => $type['code']],
                [
                    'name' => $type['name'],
                    'kind' => $type['kind'],
                    'description' => $type['description'],
                    'is_active' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        // 2. Seed Section 8.1 + Screenshot Field-Service Categories.
        $categories = [
            // Section 8.1 categories
            ['code' => 'OPS_ISSUE', 'name' => 'Operational issue', 'scope' => 'internal', 'color' => 'amber', 'sort_order' => 10],
            ['code' => 'PROJ_DEFECT', 'name' => 'Project defect', 'scope' => 'internal', 'color' => 'red', 'sort_order' => 20],
            ['code' => 'TECH_PROBLEM', 'name' => 'Technical problem', 'scope' => 'all', 'color' => 'orange', 'sort_order' => 30],
            ['code' => 'CHG_REQ', 'name' => 'Change request', 'scope' => 'all', 'color' => 'blue', 'sort_order' => 40],
            ['code' => 'RISK', 'name' => 'Risk', 'scope' => 'internal', 'color' => 'amber', 'sort_order' => 50],
            ['code' => 'BLOCKER', 'name' => 'Blocker', 'scope' => 'internal', 'color' => 'red', 'sort_order' => 60],
            ['code' => 'SVC_REQ', 'name' => 'Service request', 'scope' => 'all', 'color' => 'indigo', 'sort_order' => 70],
            ['code' => 'PROC_IMP', 'name' => 'Process improvement', 'scope' => 'internal', 'color' => 'emerald', 'sort_order' => 80],
            ['code' => 'CLIENT_ISSUE', 'name' => 'Client issue', 'scope' => 'crm', 'color' => 'orange', 'sort_order' => 90],
            ['code' => 'INCIDENT', 'name' => 'General incident', 'scope' => 'all', 'color' => 'slate', 'sort_order' => 100],

            // Field / Outlet Service Categories (from reference screenshots)
            ['code' => 'REFRIG_MAINT', 'name' => 'Refrigerator Maintenance', 'scope' => 'field_service', 'color' => 'blue', 'sort_order' => 110],
            ['code' => 'CLEANING', 'name' => 'Cleaning', 'scope' => 'field_service', 'color' => 'emerald', 'sort_order' => 120],
            ['code' => 'DRAFT_MAINT', 'name' => 'Draft Machine Maintenance', 'scope' => 'field_service', 'color' => 'indigo', 'sort_order' => 130],
            ['code' => 'CO2_DELIVERY', 'name' => 'CO2 Delivery Request', 'scope' => 'field_service', 'color' => 'amber', 'sort_order' => 140],
            ['code' => 'DRAUGHT_INSTALL', 'name' => 'Draught Machine Installation', 'scope' => 'field_service', 'color' => 'slate', 'sort_order' => 150],
        ];

        foreach ($categories as $cat) {
            DB::table('ticket_categories')->updateOrInsert(
                ['code' => $cat['code']],
                [
                    'name' => $cat['name'],
                    'scope' => $cat['scope'],
                    'color' => $cat['color'],
                    'sort_order' => $cat['sort_order'],
                    'is_active' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        // 3. Seed Field-Service Dynamic Fields and attach to field_service categories.
        $fields = [
            ['key' => 'territory', 'name' => 'Territory', 'field_type' => 'text', 'placeholder' => 'Enter Territory', 'is_filterable' => true, 'show_in_table' => true, 'sort_order' => 10],
            ['key' => 'route', 'name' => 'Route', 'field_type' => 'text', 'placeholder' => 'Enter Route', 'is_filterable' => true, 'show_in_table' => true, 'sort_order' => 20],
            ['key' => 'outlet_name', 'name' => 'Outlet Name', 'field_type' => 'text', 'placeholder' => 'Enter Outlet Name', 'is_filterable' => true, 'show_in_table' => true, 'sort_order' => 30],
            ['key' => 'outlet_code', 'name' => 'Code or ID', 'field_type' => 'text', 'placeholder' => 'Enter Code or Id', 'is_filterable' => true, 'show_in_table' => false, 'sort_order' => 40],
            ['key' => 'mobile', 'name' => 'Mobile', 'field_type' => 'phone', 'placeholder' => 'Enter Mobile Number', 'is_filterable' => false, 'show_in_table' => false, 'sort_order' => 50],
        ];

        foreach ($fields as $field) {
            DB::table('ticket_field_definitions')->updateOrInsert(
                ['key' => $field['key']],
                [
                    'name' => $field['name'],
                    'field_type' => $field['field_type'],
                    'placeholder' => $field['placeholder'],
                    'is_required' => false,
                    'is_filterable' => $field['is_filterable'],
                    'show_in_table' => $field['show_in_table'],
                    'is_global' => false,
                    'is_active' => true,
                    'sort_order' => $field['sort_order'],
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        $fieldServiceCategoryIds = DB::table('ticket_categories')
            ->where('scope', 'field_service')
            ->pluck('id');
        $fieldDefRows = DB::table('ticket_field_definitions')
            ->whereIn('key', ['territory', 'route', 'outlet_name', 'outlet_code', 'mobile'])
            ->get(['id', 'sort_order']);

        foreach ($fieldServiceCategoryIds as $categoryId) {
            foreach ($fieldDefRows as $fieldDef) {
                DB::table('ticket_category_field')->updateOrInsert(
                    [
                        'ticket_category_id' => $categoryId,
                        'ticket_field_definition_id' => $fieldDef->id,
                    ],
                    [
                        'sort_order' => $fieldDef->sort_order,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }

        // 4. Seed Default SLA Policies matching config/tickets.php.
        $slaDefaults = [
            ['priority' => 'critical', 'name' => 'Critical Priority Default SLA', 'response_hours' => 1, 'resolution_hours' => 4],
            ['priority' => 'high', 'name' => 'High Priority Default SLA', 'response_hours' => 4, 'resolution_hours' => 24],
            ['priority' => 'medium', 'name' => 'Medium Priority Default SLA', 'response_hours' => 8, 'resolution_hours' => 72],
            ['priority' => 'low', 'name' => 'Low Priority Default SLA', 'response_hours' => 24, 'resolution_hours' => 120],
        ];

        foreach ($slaDefaults as $policy) {
            $exists = DB::table('ticket_sla_policies')
                ->where('priority', $policy['priority'])
                ->whereNull('ticket_category_id')
                ->exists();

            if (! $exists) {
                DB::table('ticket_sla_policies')->insert([
                    'name' => $policy['name'],
                    'priority' => $policy['priority'],
                    'ticket_category_id' => null,
                    'response_hours' => $policy['response_hours'],
                    'resolution_hours' => $policy['resolution_hours'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive rollback handled by dropping Phase 1 tables in 2026_11_17_000001.
    }
};

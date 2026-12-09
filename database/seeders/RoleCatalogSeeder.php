<?php

namespace Database\Seeders;

use App\Authorization\PermissionRegistry;
use App\Authorization\PermissionSynchronizer;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the standard ERP role catalog.
 *
 * This seeder is authoritative for the descriptions, default data scopes and
 * permission assignments of the roles listed below. Existing active/inactive
 * status is preserved so rerunning the seeder cannot reactivate a disabled role.
 * It does not assign roles to users or organizational units.
 *
 * Run after migrations. PermissionSynchronizer first creates/updates the complete
 * code-defined permission catalog, so every permission below is checked against
 * the real registry before any role is changed.
 */
class RoleCatalogSeeder extends Seeder
{
    public function run(PermissionSynchronizer $permissionSynchronizer, PermissionRegistry $registry): void
    {
        $permissionSynchronizer->sync();

        $guard = (string) config('auth.defaults.guard', 'web');

        // Permission names are intentionally explicit. Avoid prefix matching here:
        // a future permission must not silently become part of an existing role.
        $roles = [
            'Company Administrator' => [
                'description' => 'Full administrative access to all registered ERP modules and records. Assign only to trusted system owners.',
                'data_scope' => 'all',
                'permissions' => '*',
            ],

            'System Administrator' => [
                'description' => 'Maintains login accounts, system configuration and organizational structure without managing role permissions or assigning privileged roles.',
                'data_scope' => 'all',
                'permissions' => [
                    'accounts.view', 'accounts.create', 'accounts.deactivate',
                    'roles.view',
                    'access_grants.view',
                    'organizational_units.view', 'organizational_units.create',
                    'organizational_units.update', 'organizational_units.deactivate',
                    'system_settings.view', 'system_settings.update',
                    'notifications.manage',
                ],
            ],

            'Executive' => [
                'description' => 'Company-wide, primarily read-only oversight through dashboards and operational reports. Sensitive HR and security details remain restricted.',
                'data_scope' => 'all',
                'permissions' => [
                    'dashboard.configure',
                    'employees.view', 'organizational_units.view',
                    'reports.view', 'crm_reports.view',
                    'projects.view', 'projects.view_all',
                    'tasks.view', 'tickets.view',
                    'meetings.view', 'meeting_notes.view',
                    'weekly_plans.view', 'monthly_plans.view',
                    'leave.view', 'attendance.view',
                    'documents.view', 'documents.view_all', 'documents.download',
                    'crm_leads.view', 'crm_contacts.view', 'crm_organizations.view',
                    'crm_customers.view', 'crm_opportunities.view', 'crm_activities.view',
                    'crm_campaigns.view', 'crm_segments.view',
                    'chat.view',
                ],
            ],

            'Department Head' => [
                'description' => 'Supervises work and people across the department and its subordinate units; can review departmental execution but cannot administer company-wide security.',
                'data_scope' => 'unit_tree',
                'permissions' => [
                    'own_employees.view', 'own_organizational_units.view',
                    'reports.view',
                    'leave.view', 'leave.approve',
                    'attendance.view',
                    'projects.view',
                    'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.assign_reviewer', 'tasks.estimate', 'tasks.change_status', 'tasks.review',
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign', 'tickets.change_status',
                    'meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants',
                    'meetings.manage_notes', 'meetings.manage_action_items', 'meetings.change_status',
                    'meeting_notes.view', 'meeting_notes.create', 'meeting_notes.update',
                    'weekly_plans.view', 'monthly_plans.view', 'weekly_plans.create', 'monthly_plans.create', 'weekly_plans.update', 'monthly_plans.update',
                    'weekly_plans.approve_plan', 'monthly_plans.approve_plan', 'weekly_plans.review_commitment', 'monthly_plans.review_commitment',
                    'weekly_plans.review_report', 'monthly_plans.review_report', 'weekly_plans.close', 'monthly_plans.close',
                    'chat.view', 'chat.send',
                    'documents.view', 'documents.download', 'documents.upload',
                ],
            ],

            'Team Leader' => [
                'description' => 'Coordinates a team, assigns and reviews work, and handles routine team-level supervision.',
                'data_scope' => 'unit',
                'permissions' => [
                    'employees.view',
                    'leave.view', 'leave.approve',
                    'attendance.view',
                    'projects.view',
                    'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.assign_reviewer', 'tasks.estimate', 'tasks.change_status', 'tasks.review',
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign', 'tickets.change_status',
                    'meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants',
                    'meetings.manage_action_items', 'meetings.change_status',
                    'meeting_notes.view', 'meeting_notes.create',
                    'weekly_plans.view', 'monthly_plans.view', 'weekly_plans.create', 'monthly_plans.create', 'weekly_plans.update', 'monthly_plans.update',
                    'weekly_plans.approve_plan', 'monthly_plans.approve_plan', 'weekly_plans.review_commitment', 'monthly_plans.review_commitment',
                    'weekly_plans.review_report', 'monthly_plans.review_report',
                    'chat.view', 'chat.send',
                    'documents.view', 'documents.download',
                ],
            ],

            'HR Manager' => [
                'description' => 'Leads company-wide HR operations, employee lifecycle, sensitive personnel records, leave, attendance and performance administration.',
                'data_scope' => 'all',
                'permissions' => [
                    'employees.view', 'employees.view_sensitive', 'employees.update_sensitive',
                    'employees.create', 'employees.update', 'employees.delete', 'employees.export',
                    'employees.onboard', 'employees.offboard',
                    'employees.manage_lifecycle_templates', 'employees.manage_settings',
                    'employees.view_departure_reason', 'employees.manage_training',
                    'employees.view_documents', 'employees.manage_documents',
                    'leave.view', 'leave.request', 'leave.approve', 'leave.manage_types', 'leave.manage_settings',
                    'attendance.view', 'attendance.record', 'attendance.manage',
                    'attendance.manage_schedules', 'attendance.manage_settings',
                    'performance.view', 'performance.create', 'performance.update',
                    'performance.approve', 'performance.configure', 'performance.manage_settings', 'performance.feedback',
                    'reports.view', 'reports.export', 'reports.view_hr',
                    'organizational_units.view',
                ],
            ],

            'HR Officer' => [
                'description' => 'Performs day-to-day company-wide HR administration and employee support without unrestricted access to sensitive HR fields or security controls.',
                'data_scope' => 'all',
                'permissions' => [
                    'employees.view', 'employees.create', 'employees.update', 'employees.export',
                    'employees.onboard', 'employees.manage_training',
                    'employees.view_documents', 'employees.manage_documents',
                    'leave.view', 'leave.request', 'leave.approve', 'leave.manage_types',
                    'attendance.view', 'attendance.manage', 'attendance.manage_schedules',
                    'performance.view', 'performance.create', 'performance.update', 'performance.feedback',
                    'reports.view', 'reports.view_hr',
                    'organizational_units.view',
                ],
            ],

            'Sales Manager' => [
                'description' => 'Leads the sales organization, manages CRM pipeline execution, sales-team activity and sales reporting.',
                'data_scope' => 'unit_tree',
                'permissions' => [
                    'crm_leads.view', 'crm_leads.create', 'crm_leads.update', 'crm_leads.delete', 'crm_leads.assign', 'crm_leads.convert', 'crm_leads.manage_settings', 'crm_leads.import',
                    'crm_contacts.view', 'crm_contacts.create', 'crm_contacts.update', 'crm_contacts.delete', 'crm_contacts.assign',
                    'crm_organizations.view', 'crm_organizations.create', 'crm_organizations.update', 'crm_organizations.delete', 'crm_organizations.assign', 'crm_organizations.manage_settings',
                    'crm_customers.view', 'crm_customers.create', 'crm_customers.update', 'crm_customers.delete', 'crm_customers.assign', 'crm_customers.view_documents', 'crm_customers.manage_documents', 'crm_customers.manage_settings',
                    'crm_opportunities.view', 'crm_opportunities.create', 'crm_opportunities.update', 'crm_opportunities.delete', 'crm_opportunities.assign', 'crm_opportunities.change_stage', 'crm_opportunities.manage_settings',
                    'crm_activities.view', 'crm_activities.create', 'crm_activities.update', 'crm_activities.delete', 'crm_activities.assign', 'crm_activities.manage_settings',
                    'crm_reports.view', 'crm_settings.view', 'crm_settings.manage',
                    'crm_campaigns.view',
                    'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.assign_reviewer', 'tasks.estimate', 'tasks.change_status', 'tasks.review',
                    'meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants', 'meetings.manage_notes', 'meetings.manage_action_items', 'meetings.change_status',
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign', 'tickets.change_status',
                    'projects.view', 'reports.view', 'chat.view', 'chat.send',
                ],
            ],

            'Account Executive' => [
                'description' => 'Manages assigned sales opportunities, customer relationships, contacts and follow-up activities.',
                'data_scope' => 'own',
                'permissions' => [
                    'crm_leads.view', 'crm_leads.create', 'crm_leads.update', 'crm_leads.convert', 'crm_leads.import',
                    'crm_contacts.view', 'crm_contacts.create', 'crm_contacts.update',
                    'crm_organizations.view', 'crm_organizations.create', 'crm_organizations.update',
                    'crm_customers.view', 'crm_customers.create', 'crm_customers.update',
                    'crm_opportunities.view', 'crm_opportunities.create', 'crm_opportunities.update', 'crm_opportunities.change_stage',
                    'crm_activities.view', 'crm_activities.create', 'crm_activities.update',
                    'crm_reports.view',
                    'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign_reviewer', 'tasks.change_status',
                    'meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_notes',
                    'meeting_notes.view', 'meeting_notes.create',
                    'tickets.view', 'tickets.create', 'tickets.update',
                    'projects.view', 'chat.view', 'chat.send',
                ],
            ],

            'Sales Development Representative' => [
                'description' => 'Captures and qualifies prospects, maintains lead and contact information, and records outreach and follow-up activity.',
                'data_scope' => 'own',
                'permissions' => [
                    'crm_leads.view', 'crm_leads.create', 'crm_leads.update', 'crm_leads.import',
                    'crm_contacts.view', 'crm_contacts.create', 'crm_contacts.update',
                    'crm_organizations.view',
                    'crm_activities.view', 'crm_activities.create', 'crm_activities.update',
                    'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign_reviewer', 'tasks.change_status',
                    'meetings.view', 'meetings.create',
                    'tickets.view', 'tickets.create',
                    'chat.view', 'chat.send',
                ],
            ],

            'Marketing Manager' => [
                'description' => 'Plans and manages marketing campaigns, audience segments, attribution and marketing performance.',
                'data_scope' => 'unit_tree',
                'permissions' => [
                    'crm_campaigns.view', 'crm_campaigns.create', 'crm_campaigns.update', 'crm_campaigns.delete', 'crm_campaigns.assign', 'crm_campaigns.manage_settings',
                    'crm_segments.view', 'crm_segments.create', 'crm_segments.update', 'crm_segments.delete',
                    'crm_leads.view', 'crm_contacts.view', 'crm_organizations.view', 'crm_customers.view',
                    'crm_reports.view', 'reports.view',
                    'dashboard.configure',
                    'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign_reviewer', 'tasks.change_status',
                    'meetings.view', 'meetings.create', 'meetings.update',
                    'chat.view', 'chat.send',
                ],
            ],

            'Customer Support Specialist' => [
                'description' => 'Handles customer support tickets, customer context, service follow-ups and delivery coordination.',
                'data_scope' => 'unit',
                'permissions' => [
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.change_status',
                    'crm_customers.view', 'crm_customers.update', 'crm_customers.view_documents',
                    'crm_contacts.view', 'crm_organizations.view',
                    'crm_activities.view', 'crm_activities.create', 'crm_activities.update',
                    'projects.view',
                    'tasks.view', 'tasks.change_status',
                    'meetings.view',
                    'documents.view', 'documents.download',
                    'chat.view', 'chat.send',
                ],
            ],

            'Operations Manager' => [
                'description' => 'Oversees operational delivery, projects, tasks, tickets, weekly plans, meetings, documents and operational reporting.',
                'data_scope' => 'unit_tree',
                'permissions' => [
                    'projects.view', 'projects.create', 'projects.update', 'projects.manage_members', 'projects.manage_access',
                    'projects.change_status', 'projects.approve_status', 'projects.archive',
                    'projects.view_documents', 'projects.manage_documents', 'projects.manage_risks',
                    'projects.manage_settings', 'projects.manage_scope', 'projects.approve_scope',
                    'projects.escalate_tasks', 'projects.review_escalations',
                    'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.assign_reviewer', 'tasks.estimate', 'tasks.change_status', 'tasks.review', 'tasks.approve', 'tasks.manage_settings',
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign', 'tickets.change_status', 'tickets.manage_types', 'tickets.manage_settings',
                    'weekly_plans.view', 'monthly_plans.view', 'weekly_plans.create', 'monthly_plans.create', 'weekly_plans.update', 'monthly_plans.update', 'weekly_plans.approve_plan', 'monthly_plans.approve_plan',
                    'weekly_plans.submit_commitment', 'monthly_plans.submit_commitment', 'weekly_plans.review_commitment', 'monthly_plans.review_commitment', 'weekly_plans.close', 'monthly_plans.close',
                    'weekly_plans.manage_evidence', 'monthly_plans.manage_evidence', 'weekly_plans.manage_dependencies', 'monthly_plans.manage_dependencies',
                    'weekly_plans.submit_report', 'monthly_plans.submit_report', 'weekly_plans.review_report', 'monthly_plans.review_report', 'weekly_plans.manage_settings', 'monthly_plans.manage_settings',
                    'meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants',
                    'meetings.manage_notes', 'meetings.manage_action_items', 'meetings.change_status', 'meetings.manage_attachments',
                    'meeting_notes.view', 'meeting_notes.create', 'meeting_notes.update', 'meeting_notes.delete',
                    'documents.view', 'documents.view_all', 'documents.upload', 'documents.download', 'documents.update', 'documents.approve', 'documents.share', 'documents.delete',
                    'reports.view', 'reports.export',
                    'workflow.view',
                    'chat.view', 'chat.send', 'chat.manage',
                    'dashboard.configure',
                ],
            ],

            'Project Manager' => [
                'description' => 'Plans and controls assigned projects, project teams, task execution, project risks, weekly commitments and project reporting.',
                'data_scope' => 'unit',
                'permissions' => [
                    'projects.view', 'projects.create', 'projects.update', 'projects.manage_members', 'projects.manage_access',
                    'projects.change_status', 'projects.approve_status', 'projects.archive',
                    'projects.view_documents', 'projects.manage_documents', 'projects.manage_risks',
                    'projects.manage_scope', 'projects.approve_scope', 'projects.escalate_tasks',
                    'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.assign_reviewer', 'tasks.estimate', 'tasks.change_status', 'tasks.review', 'tasks.approve',
                    'weekly_plans.view', 'monthly_plans.view', 'weekly_plans.create', 'monthly_plans.create', 'weekly_plans.update', 'monthly_plans.update', 'weekly_plans.approve_plan', 'monthly_plans.approve_plan',
                    'weekly_plans.submit_commitment', 'monthly_plans.submit_commitment', 'weekly_plans.review_commitment', 'monthly_plans.review_commitment', 'weekly_plans.close', 'monthly_plans.close',
                    'weekly_plans.manage_evidence', 'monthly_plans.manage_evidence', 'weekly_plans.manage_dependencies', 'monthly_plans.manage_dependencies',
                    'weekly_plans.submit_report', 'monthly_plans.submit_report', 'weekly_plans.review_report', 'monthly_plans.review_report',
                    'meetings.view', 'meetings.create', 'meetings.update', 'meetings.manage_participants',
                    'meetings.manage_notes', 'meetings.manage_action_items', 'meetings.change_status', 'meetings.manage_attachments',
                    'meeting_notes.view', 'meeting_notes.create', 'meeting_notes.update', 'meeting_notes.delete',
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign', 'tickets.change_status',
                    'documents.view', 'documents.upload', 'documents.download', 'documents.update', 'documents.approve', 'documents.share',
                    'chat.view', 'chat.send',
                ],
            ],

            'Project Member' => [
                'description' => 'Participates in assigned projects, updates own work, submits commitments and collaborates with the project team.',
                'data_scope' => 'own',
                'permissions' => [
                    'projects.view',
                    'tasks.view', 'tasks.update', 'tasks.assign_reviewer', 'tasks.change_status',
                    'weekly_plans.view', 'monthly_plans.view', 'weekly_plans.submit_commitment', 'monthly_plans.submit_commitment', 'weekly_plans.manage_evidence', 'monthly_plans.manage_evidence', 'weekly_plans.submit_report', 'monthly_plans.submit_report',
                    'meetings.view', 'meeting_notes.view', 'meeting_notes.create',
                    'tickets.view', 'tickets.create', 'tickets.update',
                    'documents.view', 'documents.download',
                    'chat.view', 'chat.send',
                ],
            ],

            'IT Support Officer' => [
                'description' => 'Provides technical support and maintains operational access to support tickets and basic system diagnostics without role-administration privileges.',
                'data_scope' => 'unit',
                'permissions' => [
                    'accounts.view',
                    'system_settings.view',
                    'organizational_units.view',
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign', 'tickets.change_status',
                    'documents.view', 'documents.download',
                    'chat.view', 'chat.send',
                ],
            ],

            'BPO Agent' => [
                'description' => 'Handles own BPO & Service Desk tickets using the simplified New / Open / Closed workflow, plus personal attendance, leave, and chat.',
                'data_scope' => 'own',
                'permissions' => [
                    'bpo_tickets.view', 'bpo_tickets.create', 'bpo_tickets.update', 'bpo_tickets.change_status',
                    'attendance.record', 'attendance.view',
                    'leave.request', 'leave.view',
                    'chat.view', 'chat.send',
                ],
            ],

            'BPO Team Lead' => [
                'description' => 'Supervises BPO & Service Desk agents, views all BPO tickets, and assigns or resolves escalations across the service desk.',
                'data_scope' => 'unit',
                'permissions' => [
                    'bpo_tickets.view', 'bpo_tickets.view_all', 'bpo_tickets.create',
                    'bpo_tickets.update', 'bpo_tickets.change_status', 'bpo_tickets.manage',
                    'employees.view',
                    'attendance.record', 'attendance.view',
                    'leave.request', 'leave.view',
                    'meetings.view', 'meetings.create', 'meeting_notes.view', 'meeting_notes.create',
                    'chat.view', 'chat.send',
                ],
            ],

            'BPO Manager' => [
                'description' => 'Leads the BPO & Service Desk unit, overseeing all BPO tickets, team leave approvals, reporting, and service desk operations.',
                'data_scope' => 'unit_tree',
                'permissions' => [
                    'bpo_tickets.view', 'bpo_tickets.view_all', 'bpo_tickets.create',
                    'bpo_tickets.update', 'bpo_tickets.change_status', 'bpo_tickets.manage',
                    'employees.view', 'organizational_units.view',
                    'reports.view',
                    'attendance.record', 'attendance.view',
                    'leave.request', 'leave.view', 'leave.approve',
                    'meetings.view', 'meetings.create', 'meetings.update',
                    'meetings.manage_participants', 'meetings.manage_notes',
                    'meetings.manage_action_items', 'meetings.change_status',
                    'meeting_notes.view', 'meeting_notes.create', 'meeting_notes.update',
                    'chat.view', 'chat.send',
                ],
            ],

            'Warehouse Manager' => [
                'description' => 'Oversees warehouse facilities and approves material requests, stock transfers and item assignments.',
                'data_scope' => 'all',
                'permissions' => [
                    'inventory.categories_view', 'inventory.categories_manage',
                    'inventory.items_view', 'inventory.items_create', 'inventory.items_edit', 'inventory.items_archive',
                    'inventory.warehouses_view', 'inventory.warehouses_manage',
                    'inventory.requests_view', 'inventory.requests_create', 'inventory.requests_approve', 'inventory.requests_issue',
                    'inventory.transfers_view', 'inventory.transfers_create', 'inventory.transfers_dispatch', 'inventory.transfers_receive',
                    'inventory.assignments_view', 'inventory.assignments_manage',
                ],
            ],

            'Store Keeper' => [
                'description' => 'Executes daily warehouse operations: material issuance, transfer dispatch and receipt, and assignments.',
                'data_scope' => 'all',
                'permissions' => [
                    'inventory.items_view', 'inventory.items_edit',
                    'inventory.warehouses_view',
                    'inventory.requests_view', 'inventory.requests_issue',
                    'inventory.transfers_view', 'inventory.transfers_create', 'inventory.transfers_dispatch', 'inventory.transfers_receive',
                    'inventory.assignments_view', 'inventory.assignments_manage',
                ],
            ],

            'Employee' => [
                'description' => 'Standard employee access for personal work, attendance, leave requests, collaboration and assigned project activities.',
                'data_scope' => 'own',
                'permissions' => [
                    // The personal HR pages (menus, list routes, own-record rows) need the view
                    // permissions too: attendance.record/leave.request only cover the actions.
                    'attendance.record', 'attendance.view',
                    'leave.request', 'leave.view',
                    'projects.view',
                    'tasks.view', 'tasks.change_status',
                    'weekly_plans.view', 'monthly_plans.view', 'weekly_plans.submit_commitment', 'monthly_plans.submit_commitment', 'weekly_plans.manage_evidence', 'monthly_plans.manage_evidence', 'weekly_plans.submit_report', 'monthly_plans.submit_report',
                    'meetings.view', 'meeting_notes.view', 'meeting_notes.create',
                    'tickets.view', 'tickets.create',
                    'inventory.requests_view', 'inventory.requests_create',
                    'documents.view', 'documents.download',
                    'chat.view', 'chat.send',
                ],
            ],
        ];

        // Use the code registry as the source of truth, not every row left in the
        // permissions table (which can contain detached legacy/orphan permission rows).
        $registeredNames = $registry->names();
        $permissionModels = Permission::query()
            ->where('guard_name', $guard)
            ->whereIn('name', $registeredNames)
            ->orderBy('name')
            ->get()
            ->keyBy('name');

        $missingRegistered = array_values(array_diff($registeredNames, $permissionModels->keys()->all()));

        if ($missingRegistered !== []) {
            throw new InvalidArgumentException(
                "Permission synchronization did not create all registered permissions for guard [{$guard}]: ".implode(', ', $missingRegistered)
            );
        }

        if ($permissionModels->isEmpty()) {
            throw new InvalidArgumentException("No permissions are registered for guard [{$guard}]. Check the permission registry.");
        }

        DB::transaction(function () use ($roles, $guard, $permissionModels): void {
            foreach ($roles as $name => $definition) {
                $names = $definition['permissions'] === '*'
                    ? $permissionModels->keys()->all()
                    : array_values(array_unique($definition['permissions']));

                $missing = array_values(array_diff($names, $permissionModels->keys()->all()));

                if ($missing !== []) {
                    throw new InvalidArgumentException(
                        "Role [{$name}] references unregistered permission(s): ".implode(', ', $missing)
                    );
                }

                $role = Role::query()->firstOrNew([
                    'name' => $name,
                    'guard_name' => $guard,
                ]);
                $isNewRole = ! $role->exists;

                $role->fill([
                    'description' => $definition['description'],
                    'data_scope' => $definition['data_scope'],
                ]);

                // New catalog roles start enabled; do not silently reactivate a role
                // that an administrator deliberately disabled after initial seeding.
                if ($isNewRole) {
                    $role->is_active = true;
                }

                $role->save();

                // This catalog owns the full permission set for each listed role.
                // Note: Eloquent\Collection::only() filters by model primary key (id).
                // Use toBase()->only() to filter by the collection array keys (permission names).
                $role->syncPermissions($permissionModels->toBase()->only($names)->values()->all());

                // A seeded role uses its declared role-level scope consistently.
                // Remove only this role's old per-permission overrides; leave all other
                // roles' manually configured overrides untouched.
                DB::table('role_permission_scopes')
                    ->where('role_id', $role->getKey())
                    ->delete();
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info(sprintf('Seeded %d standard ERP roles for guard [%s].', count($roles), $guard));
    }
}

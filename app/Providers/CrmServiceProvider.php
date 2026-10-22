<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Authorization\ScopeRegistry;
use App\Authorization\TaskScope;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

/** Registers CRM permissions and scopes. Run `php artisan permissions:sync` after deploy. */
class CrmServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes): void
    {
        $registry->module('crm_leads', [
            'view' => 'View leads (within the role\'s data scope, and always leads assigned to you)',
            'create' => 'Create leads',
            'update' => 'Edit leads and change their status',
            'delete' => 'Archive leads',
            'assign' => 'Change a lead\'s owner or assignee',
            'convert' => 'Convert leads into customers and opportunities',
        ]);

        $registry->module('crm_contacts', [
            'view' => 'View contacts (within data scope, and those assigned to you)',
            'create' => 'Create contacts',
            'update' => 'Edit contacts',
            'delete' => 'Archive contacts',
            'assign' => 'Change a contact\'s owner or assignee',
        ]);

        $registry->module('crm_organizations', [
            'view' => 'View organizations (within data scope)',
            'create' => 'Create organizations',
            'update' => 'Edit organizations',
            'delete' => 'Archive organizations',
            'assign' => 'Change an organization\'s owner',
        ]);

        $registry->module('crm_customers', [
            'view' => 'View customers (within data scope, and those assigned to you)',
            'create' => 'Create customers',
            'update' => 'Edit customers, link projects and services',
            'delete' => 'Archive customers',
            'assign' => 'Change a customer\'s owner or assignee',
            'view_documents' => ['description' => 'View and download customer documents', 'sensitive' => true],
            'manage_documents' => ['description' => 'Upload and remove customer documents', 'sensitive' => true],
        ]);

        $registry->module('crm_opportunities', [
            'view' => 'View opportunities (within data scope, and those assigned to you)',
            'create' => 'Create opportunities',
            'update' => 'Edit opportunities',
            'delete' => 'Archive opportunities',
            'assign' => 'Change an opportunity\'s owner or assignee',
            'change_stage' => 'Move opportunities through the pipeline',
        ]);

        $registry->module('crm_activities', [
            'view' => 'View follow-ups, calls and meetings (within data scope, and those assigned to you)',
            'create' => 'Schedule follow-ups and record calls and meetings',
            'update' => 'Edit and complete activities',
            'delete' => 'Remove activities',
            'assign' => 'Change an activity\'s owner or assignee',
        ]);

        $registry->module('crm_tickets', [
            'view' => 'View client tickets (within data scope, and those assigned to you)',
            'create' => 'Create client tickets',
            'update' => 'Edit client tickets and comment',
            'delete' => 'Remove client tickets',
            'assign' => 'Change a client ticket\'s assignee',
        ]);

        $registry->module('crm_reports', [
            'view' => 'View CRM reports (figures only cover records the person can reach)',
        ]);

        $registry->module('crm_settings', [
            'view' => 'View CRM configuration (custom fields)',
            'manage' => 'Change CRM configuration (custom fields)',
        ]);

        $registry->module('crm_audit', [
            'view' => ['description' => 'View the CRM audit log', 'sensitive' => true],
        ]);

        // Everyone can see and work on CRM records that are assigned to them.
        // The scope id is the user's own id; each model maps it to its assigned_to_id column.
        $scopes->register(new TaskScope(
            'crm_assignee',
            [
                'crm_leads.view', 'crm_leads.update', 'crm_leads.convert',
                'crm_contacts.view', 'crm_contacts.update',
                'crm_customers.view', 'crm_customers.update',
                'crm_opportunities.view', 'crm_opportunities.update', 'crm_opportunities.change_stage',
                'crm_activities.view', 'crm_activities.update',
                'crm_tickets.view', 'crm_tickets.update',
            ],
            fn (User $user) => [(int) $user->getKey()],
        ));
    }
}

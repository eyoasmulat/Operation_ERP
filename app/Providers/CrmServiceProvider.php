<?php

namespace App\Providers;

use App\Authorization\AccessResolver;
use App\Authorization\PermissionRegistry;
use App\Authorization\ScopeRegistry;
use App\Authorization\TaskScope;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\CrmTicket;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

/** Registers CRM permissions and scopes. Run `php artisan permissions:sync` after deploy. */
class CrmServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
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

        // Assignee scopes use record ids (same pattern as tasks/tickets). Empty when the
        // user has nothing assigned, so menus and capable() stay closed for strangers.
        $scopes->register(new TaskScope(
            'crm_lead_assignee',
            ['crm_leads.view', 'crm_leads.update', 'crm_leads.convert'],
            fn (User $user) => Lead::query()->where('assigned_to_id', $user->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'crm_contact_assignee',
            ['crm_contacts.view', 'crm_contacts.update'],
            fn (User $user) => Contact::query()->where('assigned_to_id', $user->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'crm_customer_assignee',
            ['crm_customers.view', 'crm_customers.update'],
            fn (User $user) => Customer::query()->where('assigned_to_id', $user->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'crm_opportunity_assignee',
            ['crm_opportunities.view', 'crm_opportunities.update', 'crm_opportunities.change_stage'],
            fn (User $user) => Opportunity::query()->where('assigned_to_id', $user->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'crm_activity_assignee',
            ['crm_activities.view', 'crm_activities.update'],
            fn (User $user) => Activity::query()->where('assigned_to_id', $user->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'crm_ticket_assignee',
            ['crm_tickets.view', 'crm_tickets.update'],
            fn (User $user) => CrmTicket::query()->where('assigned_to_id', $user->getKey())->pluck('id')->all(),
        ));

        foreach ([Lead::class, Contact::class, Customer::class, Opportunity::class, Activity::class, CrmTicket::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}

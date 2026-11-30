<?php

namespace App\Http\Controllers\Crm\Concerns;

use App\Enums\CrmEntityType;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Lookup;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\OrganizationalUnit;
use App\Models\PipelineStage;
use App\Models\Product;
use App\Models\Project;
use App\Services\Crm\CustomFieldService;
use App\Services\Crm\SchoolOnboardingService;
use Illuminate\Support\Facades\Schema;

trait LoadsCrmLookups
{
    /**
     * @return array<string, mixed>
     */
    protected function lookups(bool $withCatalog = false): array
    {
        $data = [
            'users' => SchoolOnboardingService::assignableUsersQuery()
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'organizationalUnits' => OrganizationalUnit::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('position')->orderBy('name')->get(['id', 'name', 'code', 'color']),
            'campaigns' => auth()->user()
                ? Campaign::query()->accessibleBy(auth()->user(), 'crm_campaigns.view')->whereIn('status', ['active', 'planned'])->orderBy('name')->get(['id', 'name', 'number', 'code'])
                : [],
            'organizations' => Organization::query()->accessibleBy(auth()->user(), 'crm_organizations.view')->orderBy('name')->get(['id', 'name', 'number']),
            'contacts' => Contact::query()->accessibleBy(auth()->user(), 'crm_contacts.view')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'email', 'organization_id']),
            'customers' => Customer::query()
                ->accessibleBy(auth()->user(), 'crm_customers.view')
                ->with(['organization:id,name', 'contact:id,first_name,last_name'])
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (Customer $c) => [
                    'id' => $c->id,
                    'number' => $c->number,
                    'name' => $c->displayName().' ('.$c->number.')',
                    'party_type' => $c->party_type instanceof \BackedEnum ? $c->party_type->value : (string) $c->party_type,
                    'organization_id' => $c->organization_id,
                    'contact_id' => $c->contact_id,
                ]),
            'leads' => Lead::query()
                ->accessibleBy(auth()->user(), 'crm_leads.view')
                ->whereNotIn('status', ['converted', 'unqualified'])
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn (Lead $l) => [
                    'id' => $l->id,
                    'name' => $l->fullName().($l->company_name ? " ({$l->company_name})" : " ({$l->number})"),
                    'organization_id' => $l->organization_id,
                    'contact_id' => $l->contact_id,
                    'company_name' => $l->company_name,
                ]),
            'stages' => PipelineStage::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'fieldDefinitions' => CustomFieldDefinition::query()
                ->where('is_active', true)
                ->with('options')
                ->orderBy('sort_order')
                ->get(),
        ];

        if (Schema::hasTable('lookups')) {
            $data['lookupOptions'] = [
                'organization_types' => Lookup::optionsFor('organization_types'),
                'industries' => Lookup::optionsFor('industries'),
                'closed_lost_reasons' => Lookup::optionsFor('closed_lost_reasons'),
                'document_categories' => Lookup::optionsFor('document_categories'),
            ];
        }

        if ($withCatalog) {
            $data['products'] = Product::query()
                ->where('is_active', true)
                ->with(['plans' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('name')->select(['id', 'product_id', 'name', 'code', 'billing_cycle', 'unit_price', 'currency'])])
                ->orderBy('name')
                ->get(['id', 'name', 'sku', 'unit_price', 'currency']);
            $data['projects'] = Project::query()
                ->visibleTo(auth()->user())
                ->orderBy('name')
                ->get(['id', 'name', 'project_number', 'status']);
        }

        return $data;
    }

    /**
     * @return array<string, list<array{id: int, label: string}>>
     */
    protected function relatedOptions(): array
    {
        return [
            'lead' => Lead::query()->accessibleBy(auth()->user(), 'crm_leads.view')->latest()->limit(200)->get(['id', 'number', 'first_name', 'last_name'])
                ->map(fn (Lead $lead) => ['id' => $lead->id, 'label' => "{$lead->number} — {$lead->fullName()}"])->all(),
            'contact' => Contact::query()->accessibleBy(auth()->user(), 'crm_contacts.view')->latest()->limit(200)->get(['id', 'number', 'first_name', 'last_name'])
                ->map(fn (Contact $contact) => ['id' => $contact->id, 'label' => "{$contact->number} — {$contact->fullName()}"])->all(),
            'organization' => Organization::query()->accessibleBy(auth()->user(), 'crm_organizations.view')->latest()->limit(200)->get(['id', 'number', 'name'])
                ->map(fn (Organization $organization) => ['id' => $organization->id, 'label' => "{$organization->number} — {$organization->name}"])->all(),
            'customer' => Customer::query()->accessibleBy(auth()->user(), 'crm_customers.view')->with(['organization:id,name', 'contact:id,first_name,last_name'])->latest()->limit(200)->get()
                ->map(fn (Customer $customer) => ['id' => $customer->id, 'label' => "{$customer->number} — {$customer->displayName()}"])->all(),
            'opportunity' => Opportunity::query()->accessibleBy(auth()->user(), 'crm_opportunities.view')->latest()->limit(200)->get(['id', 'number', 'name'])
                ->map(fn (Opportunity $opportunity) => ['id' => $opportunity->id, 'label' => "{$opportunity->number} — {$opportunity->name}"])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    protected function saveCustomFields(CrmEntityType $type, int $id, ?array $values): void
    {
        app(CustomFieldService::class)->saveValues($type, $id, $values ?? []);
    }
}

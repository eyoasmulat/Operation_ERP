<?php

namespace App\Services\Crm;

use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Enums\LeadStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Lookup;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Models\Product;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Settings\SettingsService;
use App\Support\CrmOptions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class LeadConversionService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly OpportunityPipelineService $pipeline,
        private readonly CrmAuditService $audit,
        private readonly FollowUpService $followUps,
    ) {}

    /**
     * @return list<string>
     */
    public static function requiredQualificationFields(): array
    {
        $fields = null;
        if (app()->bound(SettingsService::class)) {
            try {
                $fields = app(SettingsService::class)->get('crm.qualification_required_fields');
            } catch (Throwable) {
                // Fall back
            }
        }

        $fields = $fields ?? config('crm.qualification_required_fields', ['email', 'company_name']);

        return array_values(array_map('strval', (array) $fields));
    }

    public function validateQualification(Lead $lead): void
    {
        $required = self::requiredQualificationFields();
        foreach ($required as $field) {
            // For qualification validation, check lead's linked records or direct fields
            $val = $lead->{$field};
            if (blank($val)) {
                if ($field === 'email' && $lead->contact?->email) {
                    $val = $lead->contact->email;
                } elseif ($field === 'company_name' && ($lead->organization?->name || $lead->customer?->organization?->name)) {
                    $val = $lead->organization?->name ?? $lead->customer?->organization?->name;
                }
            }
            if (blank($val)) {
                $label = ucfirst(str_replace('_', ' ', $field));
                throw ValidationException::withMessages([
                    'lead' => "{$label} is required before qualifying or converting this lead.",
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{lead: Lead, organization: ?Organization, contact: Contact, customer: ?Customer, opportunity: ?Opportunity}
     */
    public function convert(Lead $lead, array $payload, User $actor): array
    {
        $this->validateQualification($lead);

        $partyType = isset($payload['party_type']) ? CustomerPartyType::from($payload['party_type']) : null;

        try {
            $result = DB::transaction(function () use ($lead, $payload, $actor, $partyType) {
                // Lock and re-read the lead so concurrent conversion waits and detects already converted state
                $lead = Lead::query()->lockForUpdate()->findOrFail($lead->getKey());

                if ($lead->isConverted()) {
                    throw ValidationException::withMessages([
                        'lead' => 'This lead has already been converted.',
                    ]);
                }

                // Deliverable D: Read lead's current links first
                $organization = $this->resolveOrganization($lead, $payload, $partyType, $actor);
                $contact = $this->resolveContact($lead, $payload, $organization, $actor);

                // Determine customer
                $customer = null;
                if ($lead->customer_id) {
                    $customer = Customer::query()->lockForUpdate()->find($lead->customer_id);
                } elseif ($organization && $organization->customer) {
                    $customer = $organization->customer;
                } elseif (! $organization && $contact && $contact->customer) {
                    $customer = $contact->customer;
                }

                $createCustomer = filter_var($payload['create_customer'] ?? true, FILTER_VALIDATE_BOOLEAN);

                if (! $customer && $createCustomer) {
                    $effectivePartyType = $partyType ?? ($organization ? CustomerPartyType::Organization : CustomerPartyType::Individual);
                    $customer = $this->createCustomer($effectivePartyType, $organization, $contact, $actor, $payload['notes'] ?? null, $lead->organizational_unit_id, $lead->owner_id ?? $actor->id);
                }

                $opportunity = null;
                $createOpportunity = filter_var($payload['create_opportunity'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($createOpportunity) {
                    $opportunity = $this->createOpportunity($lead, $payload, $organization, $contact, $customer, $actor);
                }

                // Determine converted status code from Lookups or Fallback
                $convertedStatusCode = Lookup::query()
                    ->where('type', 'lead_statuses')
                    ->where('is_converted', true)
                    ->value('code') ?? LeadStatus::Converted->value;

                $lead->fill([
                    'status' => $convertedStatusCode,
                    'converted_at' => now(),
                    'organization_id' => $organization?->id,
                    'contact_id' => $contact->id,
                    'customer_id' => $customer?->id,
                    'converted_organization_id' => $organization?->id,
                    'converted_contact_id' => $contact->id,
                    'converted_customer_id' => $customer?->id,
                    'converted_opportunity_id' => $opportunity?->id,
                ])->save();

                $this->audit->record($lead, 'converted', $actor, [
                    'organization_id' => $organization?->id,
                    'contact_id' => $contact->id,
                    'customer_id' => $customer?->id,
                    'opportunity_id' => $opportunity?->id,
                ]);

                // Propagate campaign attribution upon conversion
                app(CampaignAttributionService::class)->propagateOnConversion($lead, $customer, $opportunity, $actor);

                $this->followUps->scheduleFor($lead, 'converted', $actor);

                return compact('lead', 'organization', 'contact', 'customer', 'opportunity');
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'lead' => 'A matching record was created at the same time. Refresh the page and try the conversion again.',
            ]);
        }

        $convertedLead = $result['lead'];
        $recipientIds = array_values(array_unique(array_filter([
            $convertedLead->owner_id ? (int) $convertedLead->owner_id : null,
            $convertedLead->assigned_to_id ? (int) $convertedLead->assigned_to_id : null,
        ], fn ($id) => $id !== null && $id !== (int) $actor->id)));

        if ($recipientIds !== []) {
            $recipients = User::query()->whereIn('id', $recipientIds)->get();
            if ($recipients->isNotEmpty()) {
                $leadName = $convertedLead->fullName();
                $targetUrl = $result['opportunity']
                    ? "/crm/opportunities/{$result['opportunity']->id}"
                    : ($result['customer'] ? "/crm/customers/{$result['customer']->id}" : "/crm/leads/{$convertedLead->id}");
                $oppSuffix = $result['opportunity'] ? " and opened opportunity {$result['opportunity']->number}" : '';
                app(NotificationDispatcher::class)->send(
                    eventKey: 'crm.lead.converted',
                    recipients: $recipients,
                    title: "Lead converted: {$leadName} ({$convertedLead->number})",
                    body: "{$actor->name} converted lead {$convertedLead->number} ({$leadName}){$oppSuffix}.",
                    url: $targetUrl,
                    meta: ['lead_id' => $convertedLead->id, 'number' => $convertedLead->number],
                    subjectType: Lead::class,
                    subjectId: $convertedLead->id,
                );
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveOrganization(Lead $lead, array $payload, ?CustomerPartyType $partyType, User $actor): ?Organization
    {
        // 1. If lead is linked to an existing customer
        if ($lead->customer_id) {
            $cust = Customer::query()->with('organization')->find($lead->customer_id);
            if ($cust && $cust->organization_id) {
                return $cust->organization;
            }
            if ($cust && $cust->contact_id) {
                // Individual customer: employer is never attached as lead's organization
                return null;
            }
        }

        // 2. If party_type is explicitly individual, no organization
        if ($partyType === CustomerPartyType::Individual) {
            return null;
        }

        // 3. Lead already has an organization_id
        $orgId = $payload['organization_id'] ?? $lead->organization_id;
        if (! empty($orgId)) {
            $org = Organization::query()->lockForUpdate()->find($orgId);
            if ($org) {
                return $org;
            }
        }

        // 4. Organization from free text / name
        $name = $payload['organization_name'] ?? $lead->company_name;
        if (blank($name)) {
            if ($partyType === CustomerPartyType::Organization) {
                throw ValidationException::withMessages([
                    'organization_name' => 'An organization name is required to convert this lead as an organization customer.',
                ]);
            }

            return null;
        }

        // Match existing by normalized name
        $existing = Organization::query()->where('name', $name)->first();
        if ($existing) {
            return $existing;
        }

        // Require confirmation before auto-creating organization from free text
        $hasExplicitOrgPayload = isset($payload['organization_name']) && $payload['organization_name'] !== $lead->company_name;
        $confirmOrg = filter_var($payload['confirm_create_organization'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // If the user explicitly provided organization_name in convert payload or confirmed it
        if (! $confirmOrg && ! isset($payload['organization_name'])) {
            throw ValidationException::withMessages([
                'confirm_create_organization' => "Please confirm creating new organization '{$name}'.",
            ]);
        }

        if (! $actor->can('create', Organization::class)) {
            throw ValidationException::withMessages([
                'organization_name' => 'You do not have permission to create organizations.',
            ]);
        }

        $org = Organization::query()->create([
            'number' => $this->numbers->next('organization'),
            'name' => $name,
            'email' => $payload['organization_email'] ?? $lead->email,
            'phone' => $payload['organization_phone'] ?? $lead->phone,
            'owner_id' => $actor->id,
        ]);

        $this->audit->record($org, 'created', $actor, [
            'source' => 'lead_conversion',
            'lead_id' => $lead->id,
        ]);

        return $org;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveContact(Lead $lead, array $payload, ?Organization $organization, User $actor): Contact
    {
        // 1. If lead is an individual customer lead, use customer contact
        if ($lead->customer_id) {
            $cust = Customer::query()->with('contact')->find($lead->customer_id);
            if ($cust && $cust->contact) {
                return $cust->contact;
            }
        }

        // 2. Existing contact_id on lead or payload
        $contactId = $payload['contact_id'] ?? $lead->contact_id;
        if (! empty($contactId)) {
            $contact = Contact::query()->lockForUpdate()->find($contactId);
            if ($contact) {
                // If organization is present and contact is unaffiliated, associate contact with organization
                if ($organization && $contact->organization_id === null) {
                    $contact->update(['organization_id' => $organization->id]);
                }

                return $contact;
            }
        }

        // 3. Duplicate check with warn and confirm (Deliverable C & D: never hard-block)
        $email = $payload['email'] ?? $lead->email;
        if (filled($email)) {
            $duplicate = Contact::query()->where('email', $email)->first();
            if ($duplicate !== null) {
                $confirmDuplicate = filter_var($payload['confirm_duplicate_contact'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $useExisting = filter_var($payload['use_existing_contact'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($useExisting) {
                    if ($organization && $duplicate->organization_id === null) {
                        $duplicate->update(['organization_id' => $organization->id]);
                    }

                    return $duplicate;
                }

                if (! $confirmDuplicate) {
                    throw ValidationException::withMessages([
                        'email' => "A contact with email '{$email}' already exists ({$duplicate->fullName()}). Confirm whether to use existing or create a new contact anyway.",
                    ]);
                }
            }
        }

        if (! $actor->can('create', Contact::class)) {
            throw ValidationException::withMessages([
                'contact' => 'You do not have permission to create contacts.',
            ]);
        }

        $contact = Contact::query()->create([
            'number' => $this->numbers->next('contact'),
            'organization_id' => $organization?->id,
            'first_name' => $payload['first_name'] ?? $lead->first_name,
            'last_name' => $payload['last_name'] ?? $lead->last_name,
            'email' => $email,
            'phone' => $payload['phone'] ?? $lead->phone,
            'title' => $payload['title'] ?? $lead->title,
            'owner_id' => $lead->owner_id ?? $actor->id,
            'assigned_to_id' => $lead->assigned_to_id ?? $actor->id,
            'organizational_unit_id' => $lead->organizational_unit_id,
        ]);

        $this->audit->record($contact, 'created', $actor, [
            'source' => 'lead_conversion',
            'lead_id' => $lead->id,
            'organization_id' => $organization?->id,
        ]);

        return $contact;
    }

    private function createCustomer(
        CustomerPartyType $partyType,
        ?Organization $organization,
        Contact $contact,
        User $actor,
        ?string $notes,
        ?int $organizationalUnitId = null,
        ?int $ownerId = null,
    ): Customer {
        $resolvedOwnerId = $ownerId ?? $actor->id;

        if ($partyType === CustomerPartyType::Organization) {
            if ($organization === null) {
                throw ValidationException::withMessages([
                    'organization_id' => 'An organization is required for an organization customer.',
                ]);
            }

            if ($organization->customer()->exists()) {
                return $organization->customer;
            }

            return Customer::query()->create([
                'number' => $this->numbers->next('customer'),
                'party_type' => CustomerPartyType::Organization,
                'organization_id' => $organization->id,
                'contact_id' => null,
                'status' => CustomerStatus::Active,
                'notes' => $notes,
                'owner_id' => $resolvedOwnerId,
                'organizational_unit_id' => $organizationalUnitId,
            ]);
        }

        if ($contact->customer()->exists()) {
            return $contact->customer;
        }

        return Customer::query()->create([
            'number' => $this->numbers->next('customer'),
            'party_type' => CustomerPartyType::Individual,
            'organization_id' => null,
            'contact_id' => $contact->id,
            'status' => CustomerStatus::Active,
            'notes' => $notes,
            'owner_id' => $resolvedOwnerId,
            'organizational_unit_id' => $organizationalUnitId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createOpportunity(
        Lead $lead,
        array $payload,
        ?Organization $organization,
        Contact $contact,
        ?Customer $customer,
        User $actor,
    ): Opportunity {
        $stageId = $payload['pipeline_stage_id'] ?? PipelineStage::query()->orderBy('sort_order')->value('id');

        if ($stageId === null) {
            throw ValidationException::withMessages([
                'pipeline_stage_id' => 'No pipeline stage is configured.',
            ]);
        }

        // Rule: An individual customer's employer is never attached as the opportunity's organization
        $opportunityOrgId = null;
        if ($customer && ($customer->party_type === CustomerPartyType::Organization || $customer->party_type === 'organization')) {
            $opportunityOrgId = $customer->organization_id ?? $organization?->id;
        } elseif (! $customer && $organization) {
            $opportunityOrgId = $organization->id;
        }

        $opportunity = Opportunity::query()->create([
            'number' => $this->numbers->next('opportunity'),
            'name' => $payload['opportunity_name'] ?? ($organization?->name ?: ($lead->company_name ?: $contact->fullName())),
            'lead_id' => $lead->id,
            'customer_id' => $customer?->id,
            'organization_id' => $opportunityOrgId,
            'primary_contact_id' => $contact->id,
            'pipeline_stage_id' => $stageId,
            'estimated_amount' => $payload['estimated_amount'] ?? 0,
            'currency' => $payload['currency'] ?? CrmOptions::defaultCurrency(),
            'owner_id' => $lead->owner_id ?? $actor->id,
            'assigned_to_id' => $lead->assigned_to_id ?? $actor->id,
            'organizational_unit_id' => $lead->organizational_unit_id,
        ]);

        $this->pipeline->recordInitialStage($opportunity, $actor, 'Created from lead conversion');
        $this->followUps->scheduleFor($opportunity, 'created', $actor);

        // Seed line items from the lead's product lines (snapshots frozen by the quoting service).
        $leadLines = $lead->products()->get([
            'products.id',
            'products.name',
            'products.sku',
            'products.unit_price',
            'lead_product.product_plan_id',
            'lead_product.plan_name',
            'lead_product.description',
            'lead_product.quantity',
            'lead_product.unit_price as pivot_unit_price',
            'lead_product.discount_amount',
        ]);

        if ($leadLines->isNotEmpty()) {
            app(OpportunityQuotingService::class)->syncLineItems(
                $opportunity,
                $leadLines->map(fn (Product $product) => [
                    'product_id' => $product->id,
                    'product_plan_id' => $product->pivot->product_plan_id,
                    'plan_name' => $product->pivot->plan_name,
                    'description' => $product->pivot->description,
                    'quantity' => $product->pivot->quantity,
                    'unit_price' => $product->pivot->unit_price,
                    'discount_amount' => $product->pivot->discount_amount,
                ])->all()
            );
        }

        return $opportunity;
    }
}

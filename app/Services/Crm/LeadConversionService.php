<?php

namespace App\Services\Crm;

use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Enums\LeadStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Models\User;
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
            if (blank($lead->{$field})) {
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

        $partyType = CustomerPartyType::from($payload['party_type']);

        try {
            return DB::transaction(function () use ($lead, $payload, $actor, $partyType) {
                // Lock and re-read the lead so a concurrent conversion of the same lead waits here and
                // then sees the converted state instead of creating a second set of records.
                $lead = Lead::query()->lockForUpdate()->findOrFail($lead->getKey());

                if ($lead->isConverted()) {
                    throw ValidationException::withMessages([
                        'lead' => 'This lead has already been converted.',
                    ]);
                }

                $organization = $this->resolveOrganization($lead, $payload, $partyType, $actor);
                $contact = $this->resolveContact($lead, $payload, $organization, $actor);
                $customer = null;

                if ($payload['create_customer'] ?? true) {
                    $customer = $this->createCustomer($partyType, $organization, $contact, $actor, $payload['notes'] ?? null);
                }

                $opportunity = null;

                if ($payload['create_opportunity'] ?? false) {
                    $opportunity = $this->createOpportunity($lead, $payload, $organization, $contact, $customer, $actor);
                }

                $lead->fill([
                    'status' => LeadStatus::Converted,
                    'converted_at' => now(),
                    'organization_id' => $organization?->id,
                    'contact_id' => $contact->id,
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

                $this->followUps->scheduleFor($lead, 'converted', $actor);

                return compact('lead', 'organization', 'contact', 'customer', 'opportunity');
            });
        } catch (UniqueConstraintViolationException) {
            // A unique index (for example one customer per organization or contact)
            // rejected a record created concurrently by another request. The whole conversion rolled back.
            throw ValidationException::withMessages([
                'lead' => 'A matching record was created at the same time. Refresh the page and try the conversion again.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveOrganization(Lead $lead, array $payload, CustomerPartyType $partyType, User $actor): ?Organization
    {
        if ($partyType === CustomerPartyType::Individual) {
            return null;
        }

        if (! empty($payload['organization_id'])) {
            $organization = Organization::query()->lockForUpdate()->find($payload['organization_id']);

            if ($organization === null) {
                throw ValidationException::withMessages([
                    'organization_id' => 'The selected organization is invalid.',
                ]);
            }

            return $organization;
        }

        $name = $payload['organization_name'] ?? $lead->company_name;

        if (! filled($name)) {
            throw ValidationException::withMessages([
                'organization_name' => 'An organization name is required to convert this lead.',
            ]);
        }

        $existing = Organization::query()->where('name', $name)->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'organization_name' => 'An organization with this name already exists. Select it instead of creating a duplicate.',
            ]);
        }

        return Organization::query()->create([
            'number' => $this->numbers->next('organization'),
            'name' => $name,
            'email' => $payload['organization_email'] ?? $lead->email,
            'phone' => $payload['organization_phone'] ?? $lead->phone,
            'owner_id' => $actor->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveContact(Lead $lead, array $payload, ?Organization $organization, User $actor): Contact
    {
        if (! empty($payload['contact_id'])) {
            $contact = Contact::query()->lockForUpdate()->find($payload['contact_id']);

            if ($contact === null) {
                throw ValidationException::withMessages([
                    'contact_id' => 'The selected contact is invalid.',
                ]);
            }

            return $contact;
        }

        $email = $payload['email'] ?? $lead->email;

        if (filled($email)) {
            $duplicate = Contact::query()->where('email', $email)->first();

            if ($duplicate !== null) {
                throw ValidationException::withMessages([
                    'email' => 'A contact with this email already exists. Select the existing contact to continue.',
                ]);
            }
        }

        return Contact::query()->create([
            'number' => $this->numbers->next('contact'),
            'organization_id' => $organization?->id,
            'first_name' => $payload['first_name'] ?? $lead->first_name,
            'last_name' => $payload['last_name'] ?? $lead->last_name,
            'email' => $email,
            'phone' => $payload['phone'] ?? $lead->phone,
            'title' => $payload['title'] ?? $lead->title,
            'owner_id' => $actor->id,
            'assigned_to_id' => $lead->assigned_to_id ?? $actor->id,
        ]);
    }

    private function createCustomer(
        CustomerPartyType $partyType,
        ?Organization $organization,
        Contact $contact,
        User $actor,
        ?string $notes,
    ): Customer {
        if ($partyType === CustomerPartyType::Organization) {
            if ($organization === null) {
                throw ValidationException::withMessages([
                    'organization_id' => 'An organization is required for an organization customer.',
                ]);
            }

            if ($organization->customer()->exists()) {
                throw ValidationException::withMessages([
                    'organization_id' => 'This organization already has a customer account.',
                ]);
            }

            return Customer::query()->create([
                'number' => $this->numbers->next('customer'),
                'party_type' => CustomerPartyType::Organization,
                'organization_id' => $organization->id,
                'contact_id' => null,
                'status' => CustomerStatus::Active,
                'notes' => $notes,
                'owner_id' => $actor->id,
            ]);
        }

        if ($contact->customer()->exists()) {
            throw ValidationException::withMessages([
                'contact_id' => 'This contact already has an individual customer account.',
            ]);
        }

        return Customer::query()->create([
            'number' => $this->numbers->next('customer'),
            'party_type' => CustomerPartyType::Individual,
            'organization_id' => null,
            'contact_id' => $contact->id,
            'status' => CustomerStatus::Active,
            'notes' => $notes,
            'owner_id' => $actor->id,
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

        $opportunity = Opportunity::query()->create([
            'number' => $this->numbers->next('opportunity'),
            'name' => $payload['opportunity_name'] ?? ($lead->company_name ?: $lead->fullName()),
            'lead_id' => $lead->id,
            'customer_id' => $customer?->id,
            'organization_id' => $organization?->id,
            'primary_contact_id' => $contact->id,
            'pipeline_stage_id' => $stageId,
            'estimated_amount' => $payload['estimated_amount'] ?? 0,
            'currency' => $payload['currency'] ?? CrmOptions::defaultCurrency(),
            'owner_id' => $actor->id,
            'assigned_to_id' => $lead->assigned_to_id ?? $actor->id,
        ]);

        $this->pipeline->recordInitialStage($opportunity, $actor, 'Created from lead conversion');

        return $opportunity;
    }
}

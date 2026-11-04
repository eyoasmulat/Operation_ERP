<?php

namespace App\Services\Crm;

use App\Enums\CustomerPartyType;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CrmAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Customer
    {
        $partyType = $data['party_type'] instanceof CustomerPartyType
            ? $data['party_type']
            : CustomerPartyType::from($data['party_type']);

        try {
            return DB::transaction(function () use ($data, $actor, $partyType) {
                // Lock the identity row and re-check inside the transaction so two concurrent requests
                // cannot both pass the "no customer yet" check.
                $this->assertIdentity($partyType, $data['organization_id'] ?? null, $data['contact_id'] ?? null);

                $customer = Customer::query()->create([
                    'number' => $this->numbers->next('customer'),
                    'party_type' => $partyType,
                    'organization_id' => $partyType === CustomerPartyType::Organization ? $data['organization_id'] : null,
                    'contact_id' => $partyType === CustomerPartyType::Individual ? $data['contact_id'] : null,
                    'status' => $data['status'] ?? 'active',
                    'notes' => $data['notes'] ?? null,
                    'owner_id' => $data['owner_id'] ?? $actor->id,
                    'assigned_to_id' => $data['assigned_to_id'] ?? null,
                ]);

                $this->audit->record($customer, 'created', $actor);

                return $customer;
            });
        } catch (UniqueConstraintViolationException) {
            // The unique index on organization_id / contact_id is the final guard against a concurrent create.
            throw ValidationException::withMessages($partyType === CustomerPartyType::Organization
                ? ['organization_id' => 'This organization already has a customer account.']
                : ['contact_id' => 'This contact already has an individual customer account.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, array $data, User $actor): Customer
    {
        unset($data['party_type'], $data['organization_id'], $data['contact_id'], $data['number'], $data['custom_fields']);

        $customer->update($data);
        $this->audit->record($customer, 'updated', $actor, ['changes' => array_keys($data)]);

        return $customer->refresh();
    }

    public function archive(Customer $customer, User $actor): void
    {
        $customer->delete();
        $this->audit->record($customer, 'archived', $actor);
    }

    private function assertIdentity(CustomerPartyType $partyType, mixed $organizationId, mixed $contactId): void
    {
        if ($partyType === CustomerPartyType::Organization) {
            if (! $organizationId) {
                throw ValidationException::withMessages([
                    'organization_id' => 'An organization is required for an organization customer.',
                ]);
            }

            $organization = Organization::query()->lockForUpdate()->find($organizationId);

            if ($organization === null) {
                throw ValidationException::withMessages(['organization_id' => 'The selected organization is invalid.']);
            }

            if ($organization->customer()->exists()) {
                throw ValidationException::withMessages([
                    'organization_id' => 'This organization already has a customer account.',
                ]);
            }

            return;
        }

        if (! $contactId) {
            throw ValidationException::withMessages([
                'contact_id' => 'A contact is required for an individual customer.',
            ]);
        }

        $contact = Contact::query()->lockForUpdate()->find($contactId);

        if ($contact === null) {
            throw ValidationException::withMessages(['contact_id' => 'The selected contact is invalid.']);
        }

        if ($contact->customer()->exists()) {
            throw ValidationException::withMessages([
                'contact_id' => 'This contact already has an individual customer account.',
            ]);
        }
    }
}

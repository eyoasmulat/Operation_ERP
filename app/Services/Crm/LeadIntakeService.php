<?php

namespace App\Services\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomerPartyType;
use App\Enums\LeadStatus;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\LeadProduct;
use App\Models\Organization;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeadIntakeService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CrmAuditService $audit,
        private readonly CustomFieldService $customFields,
        private readonly FollowUpService $followUps,
        private readonly LeadDuplicateDetectionService $duplicates,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  bool  $notifyAssignee  Bulk paths (e.g. import) pass false to avoid one notification per row.
     * @param  bool  $scheduleFollowUps  Bulk paths pass false so historical rows don't trigger "new lead" automation.
     */
    public function create(array $data, User $actor, bool $notifyAssignee = true, bool $scheduleFollowUps = true): Lead
    {
        $this->assertNoUnconfirmedDuplicates($data);

        $notifyAssigneeId = null;

        $lead = DB::transaction(function () use ($data, $actor, $notifyAssignee, $scheduleFollowUps, &$notifyAssigneeId) {
            $entryMode = $data['entry_mode'] ?? 'new_person';

            $contact = null;
            $organization = null;
            $customer = null;

            // 1. Resolve records based on entry mode
            switch ($entryMode) {
                case 'existing_contact':
                    $contactId = $data['contact_id'] ?? null;
                    if (! $contactId) {
                        throw ValidationException::withMessages([
                            'contact_id' => 'Please select an existing contact.',
                        ]);
                    }
                    $contact = Contact::query()->findOrFail($contactId);
                    // Inherit organization if not explicitly passed
                    $organizationId = $data['organization_id'] ?? $contact->organization_id;
                    if ($organizationId) {
                        $organization = Organization::query()->findOrFail($organizationId);
                    }
                    if (! empty($data['customer_id'])) {
                        $customer = Customer::query()->with(['organization', 'contact'])->findOrFail($data['customer_id']);
                    }
                    break;

                case 'existing_organization':
                    $organizationId = $data['organization_id'] ?? null;
                    if (! $organizationId) {
                        throw ValidationException::withMessages([
                            'organization_id' => 'Please select an existing organization.',
                        ]);
                    }
                    $organization = Organization::query()->findOrFail($organizationId);

                    if (! empty($data['customer_id'])) {
                        $customer = Customer::query()->with(['organization', 'contact'])->findOrFail($data['customer_id']);
                    }

                    if (! empty($data['contact_id'])) {
                        $contact = Contact::query()->findOrFail($data['contact_id']);
                    } else {
                        // Create a new contact under this organization
                        if (! $actor->can('create', Contact::class)) {
                            throw ValidationException::withMessages([
                                'contact' => 'You do not have permission to create a new contact.',
                            ]);
                        }
                        $contact = $this->createContactFromData($data, $organization, $actor);
                    }
                    break;

                case 'existing_customer':
                    $customerId = $data['customer_id'] ?? null;
                    if (! $customerId) {
                        throw ValidationException::withMessages([
                            'customer_id' => 'Please select an existing customer.',
                        ]);
                    }
                    $customer = Customer::query()->with(['organization', 'contact'])->findOrFail($customerId);

                    if ($customer->party_type === CustomerPartyType::Organization || $customer->party_type === 'organization') {
                        $organization = ! empty($data['organization_id'])
                            ? Organization::query()->findOrFail($data['organization_id'])
                            : $customer->organization;

                        if (! empty($data['contact_id'])) {
                            $contact = Contact::query()->findOrFail($data['contact_id']);
                        } else {
                            if (! empty($data['first_name']) || ! empty($data['last_name'])) {
                                if (! $actor->can('create', Contact::class)) {
                                    throw ValidationException::withMessages([
                                        'contact' => 'You do not have permission to create a new contact.',
                                    ]);
                                }
                                $contact = $this->createContactFromData($data, $organization, $actor);
                            }
                        }
                    } else {
                        // Individual customer: use the customer's contact
                        $contact = $customer->contact;
                        if (! empty($data['organization_id'])) {
                            $organization = Organization::query()->findOrFail($data['organization_id']);
                        }
                    }
                    break;

                case 'new_person':
                default:
                    if (! empty($data['customer_id'])) {
                        $customer = Customer::query()->with(['organization', 'contact'])->findOrFail($data['customer_id']);
                    }
                    // If an organization was picked, verify permission or resolve it
                    if (! empty($data['organization_id'])) {
                        $organization = Organization::query()->findOrFail($data['organization_id']);
                    } elseif (! empty($data['organization_name']) && ($data['create_organization_now'] ?? false)) {
                        if (! $actor->can('create', Organization::class)) {
                            throw ValidationException::withMessages([
                                'organization_name' => 'You do not have permission to create organizations.',
                            ]);
                        }
                        $organization = Organization::query()->create([
                            'number' => $this->numbers->next('organization'),
                            'name' => $data['organization_name'],
                            'email' => $data['organization_email'] ?? null,
                            'phone' => $data['organization_phone'] ?? null,
                            'owner_id' => $actor->id,
                        ]);
                        $this->audit->record($organization, 'created', $actor, [
                            'source' => 'lead_intake',
                        ]);
                    }

                    // Create contact
                    if (! $actor->can('create', Contact::class)) {
                        throw ValidationException::withMessages([
                            'contact' => 'You do not have permission to create contacts.',
                        ]);
                    }
                    $contact = $this->createContactFromData($data, $organization, $actor);
                    break;
            }

            // 2. Consistency Checks, then apply the writes they authorize
            $this->validateConsistency($contact, $organization, $customer, $data);
            $this->applyConfirmedContactLink($contact, $organization, $data);

            // 3. Raw intake snapshot
            $rawIntake = [
                'first_name' => $data['first_name'] ?? $contact?->first_name,
                'last_name' => $data['last_name'] ?? $contact?->last_name,
                'email' => $data['email'] ?? $contact?->email,
                'phone' => $data['phone'] ?? $contact?->phone,
                'title' => $data['title'] ?? $contact?->title,
                'company_name' => $data['company_name'] ?? $data['organization_name'] ?? $organization?->name,
                'entry_mode' => $entryMode,
            ];

            // 4. Create Lead
            $lead = Lead::query()->create([
                'number' => $this->numbers->next('lead'),
                'source_id' => $data['source_id'] ?? null,
                'status' => $data['status'] ?? LeadStatus::New->value,
                'first_name' => $rawIntake['first_name'] ?? 'Unknown',
                'last_name' => $rawIntake['last_name'] ?? 'Contact',
                'email' => $rawIntake['email'] ?? null,
                'phone' => $rawIntake['phone'] ?? null,
                'company_name' => $rawIntake['company_name'] ?? null,
                'title' => $rawIntake['title'] ?? null,
                'budget_min' => $data['budget_min'] ?? null,
                'budget_max' => $data['budget_max'] ?? null,
                'notes' => $data['notes'] ?? null,
                'raw_intake' => $rawIntake,
                'organization_id' => $organization?->id,
                'contact_id' => $contact?->id,
                'customer_id' => $customer?->id,
                'owner_id' => $data['owner_id'] ?? $actor->id,
                'assigned_to_id' => $data['assigned_to_id'] ?? null,
                'organizational_unit_id' => $data['organizational_unit_id'] ?? null,
            ]);

            // Save custom fields if present
            if (! empty($data['custom_fields'])) {
                $this->customFields->saveValues(CrmEntityType::Lead, $lead->id, $data['custom_fields']);
            }

            // Link products of interest (full quotation line details)
            if (array_key_exists('line_items', $data) && is_array($data['line_items'])) {
                LeadProduct::syncForLead($lead, $data['line_items']);
            }

            // Lead Assignment
            $assignmentService = app(LeadAssignmentService::class);
            if (empty($data['assigned_to_id']) && $assignmentService->isEnabled()) {
                $assignmentService->assignLead($lead, $actor, $assignmentService->strategy(), 'Automatic intake assignment', $notifyAssignee);
            } elseif (! empty($lead->assigned_to_id)) {
                LeadAssignmentHistory::query()->create([
                    'lead_id' => $lead->id,
                    'previous_owner_id' => null,
                    'new_owner_id' => $lead->owner_id,
                    'previous_assigned_to_id' => null,
                    'new_assigned_to_id' => $lead->assigned_to_id,
                    'assigned_by_user_id' => $actor->id,
                    'assignment_strategy' => 'manual',
                    'reason' => 'Assigned during lead intake',
                    'assigned_at' => now(),
                ]);

                if ((int) $lead->assigned_to_id !== (int) $actor->id) {
                    $notifyAssigneeId = (int) $lead->assigned_to_id;
                }
            }

            // Audit
            $this->audit->record($lead, 'created', $actor, [
                'entry_mode' => $entryMode,
                'contact_id' => $contact?->id,
                'organization_id' => $organization?->id,
                'customer_id' => $customer?->id,
            ]);

            // Campaign attribution touch if campaign_id is provided
            $campaignId = $data['campaign_id'] ?? null;
            if (! empty($campaignId)) {
                $campaign = Campaign::query()->find($campaignId);
                if ($campaign) {
                    app(CampaignAttributionService::class)->recordTouch($lead, $campaign, [
                        'touch_channel' => $data['channel'] ?? $campaign->channel,
                        'utm_source' => $data['utm_source'] ?? null,
                        'utm_medium' => $data['utm_medium'] ?? null,
                        'utm_campaign' => $data['utm_campaign'] ?? $campaign->code,
                        'utm_content' => $data['utm_content'] ?? null,
                    ], $actor);
                }
            }

            // Schedule follow-ups
            if ($scheduleFollowUps) {
                $this->followUps->scheduleFor($lead, 'created', $actor);
            }

            return $lead;
        });

        if ($notifyAssignee && $notifyAssigneeId !== null) {
            $assignee = User::query()->find($notifyAssigneeId);
            if ($assignee) {
                $leadName = $lead->fullName();
                app(NotificationDispatcher::class)->send(
                    eventKey: 'crm.lead.assigned',
                    recipients: [$assignee],
                    title: "New lead assigned: {$leadName} ({$lead->number})",
                    body: "{$actor->name} assigned lead {$lead->number} ({$leadName}) to you.",
                    url: "/crm/leads/{$lead->id}",
                    meta: ['lead_id' => $lead->id, 'number' => $lead->number],
                    subjectType: Lead::class,
                    subjectId: $lead->id,
                );
            }
        }

        return $lead;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createContactFromData(array $data, ?Organization $organization, User $actor): Contact
    {
        $contact = Contact::query()->create([
            'number' => $this->numbers->next('contact'),
            'organization_id' => $organization?->id,
            'first_name' => $data['first_name'] ?? 'Unknown',
            'last_name' => $data['last_name'] ?? 'Contact',
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'title' => $data['title'] ?? null,
            'owner_id' => $data['owner_id'] ?? $actor->id,
            'assigned_to_id' => $data['assigned_to_id'] ?? $actor->id,
            'organizational_unit_id' => $data['organizational_unit_id'] ?? null,
        ]);

        $this->audit->record($contact, 'created', $actor, [
            'source' => 'lead_intake',
            'organization_id' => $organization?->id,
        ]);

        return $contact;
    }

    /**
     * Consistency rules (read-only — this method never writes):
     * 1. If contact_id and organization_id are both set, the contact's organization must equal the lead's organization.
     *    A contact with no organization requires explicit confirmation via the link_contact_to_organization flag.
     * 2. If customer_id is set:
     *    - Organization customer: lead's organization (if set) must match customer's organization, and contact (if set) must belong to it.
     *    - Individual customer: lead's contact must be customer's contact.
     * 3. Do not auto-attach an individual customer's employer as the lead's organization.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when the submitted combination is inconsistent
     */
    public function validateConsistency(?Contact $contact, ?Organization $organization, ?Customer $customer, array $data = []): void
    {
        if ($contact && $organization) {
            if ($contact->organization_id !== null && (int) $contact->organization_id !== (int) $organization->id) {
                throw ValidationException::withMessages([
                    'organization_id' => 'The selected contact belongs to a different organization ('.($contact->organization?->name ?? 'ID: '.$contact->organization_id).').',
                ]);
            }

            if ($contact->organization_id === null) {
                $confirmLink = filter_var($data['link_contact_to_organization'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if (! $confirmLink) {
                    throw ValidationException::withMessages([
                        'link_contact_to_organization' => 'The contact is unaffiliated. Please confirm if you wish to link this contact to '.$organization->name.'.',
                    ]);
                }
            }
        }

        if ($customer) {
            $isOrgCustomer = $customer->party_type === CustomerPartyType::Organization || $customer->party_type === 'organization';

            if ($isOrgCustomer) {
                if ($organization && (int) $organization->id !== (int) $customer->organization_id) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'The selected customer organization does not match the lead organization.',
                    ]);
                }
                if ($contact && $contact->organization_id && (int) $contact->organization_id !== (int) $customer->organization_id) {
                    throw ValidationException::withMessages([
                        'contact_id' => 'The selected contact does not belong to the customer organization.',
                    ]);
                }
            } else {
                // Individual customer
                if ($contact && (int) $contact->id !== (int) $customer->contact_id) {
                    throw ValidationException::withMessages([
                        'contact_id' => 'For individual customers, the lead contact must be the customer contact.',
                    ]);
                }
                // Individual customer's employer is NOT attached as lead's organization
                if ($organization !== null) {
                    throw ValidationException::withMessages([
                        'organization_id' => 'Individual customers cannot have an organization attached to their lead.',
                    ]);
                }
            }
        }
    }

    /**
     * Apply the one write that validateConsistency() authorizes: linking an unaffiliated
     * contact to the lead's organization after the user explicitly confirmed it.
     *
     * Kept separate so validation stays side-effect free and can be reused for dry runs.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyConfirmedContactLink(?Contact $contact, ?Organization $organization, array $data = []): void
    {
        if (! $contact || ! $organization || $contact->organization_id !== null) {
            return;
        }

        $confirmLink = filter_var($data['link_contact_to_organization'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! $confirmLink) {
            return;
        }

        $contact->update(['organization_id' => $organization->id]);
    }

    /**
     * Server-side duplicate gate for lead creation.
     *
     * The create form offers a "proceed anyway" acknowledgement; without it an exact
     * email/phone match on an existing lead or contact blocks the create. Matches are
     * candidates for human review only — this never merges or rewrites anything.
     *
     * Runs before any write, so a rejection costs no rollback.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when a match exists and confirm_duplicate is not set
     */
    private function assertNoUnconfirmedDuplicates(array $data): void
    {
        if (filter_var($data['confirm_duplicate'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $email = (string) ($data['email'] ?? '');
        $phone = (string) ($data['phone'] ?? '');

        if (trim($email) === '' && trim($phone) === '') {
            return;
        }

        // Records we are deliberately linking to are not duplicates of themselves.
        $excludeContactIds = [];
        if (! empty($data['contact_id'])) {
            $excludeContactIds[] = (int) $data['contact_id'];
        }
        if (! empty($data['customer_id'])) {
            $customerContactId = Customer::query()->whereKey($data['customer_id'])->value('contact_id');
            if ($customerContactId !== null) {
                $excludeContactIds[] = (int) $customerContactId;
            }
        }

        $matches = $this->duplicates->exactMatches($email, $phone, excludeContactIds: $excludeContactIds);

        if ($matches === []) {
            return;
        }

        throw ValidationException::withMessages([
            'confirm_duplicate' => 'Possible duplicate: '.implode(' ', array_column($matches, 'message'))
                .' Tick "Proceed and create new lead anyway" to create it regardless.',
        ]);
    }
}

<?php

namespace App\Services\Crm;

use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\ActivityExternalAttendee;
use App\Models\ActivityLink;
use App\Models\CampaignAttributionTouch;
use App\Models\CampaignLead;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\LeadProduct;
use App\Models\LeadScoreHistory;
use App\Models\MergeHistory;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class DuplicateMergeService
{
    public function __construct(
        private readonly ?CrmAuditService $audit = null,
    ) {}

    /**
     * Merge $losing organization into $master organization.
     */
    public function mergeOrganizations(Organization $master, Organization $losing, User $actor, ?string $reason = null): Organization
    {
        if ($master->id === $losing->id) {
            throw ValidationException::withMessages([
                'master' => 'Cannot merge an organization with itself.',
            ]);
        }

        return DB::transaction(function () use ($master, $losing, $actor, $reason) {
            /** @var Organization $lockedMaster */
            $lockedMaster = Organization::query()->lockForUpdate()->findOrFail($master->id);
            /** @var Organization $lockedLosing */
            $lockedLosing = Organization::query()->lockForUpdate()->findOrFail($losing->id);

            // Customer XOR check: reject merging if both have formal customer records
            $masterCustomer = Customer::query()->where('organization_id', $lockedMaster->id)->first();
            $losingCustomer = Customer::query()->where('organization_id', $lockedLosing->id)->first();

            if ($masterCustomer && $losingCustomer) {
                throw ValidationException::withMessages([
                    'merge' => 'Both organizations have active formal Customer accounts and cannot be merged automatically. Resolve customer accounts manually first.',
                ]);
            }

            // Snapshot losing record
            $losingSnapshot = $lockedLosing->toArray();

            // Reassign dependent records
            $reassignedCounts = [];

            $reassignedCounts['contacts'] = Contact::query()
                ->where('organization_id', $lockedLosing->id)
                ->update(['organization_id' => $lockedMaster->id]);

            $reassignedCounts['leads'] = Lead::query()
                ->where('organization_id', $lockedLosing->id)
                ->update(['organization_id' => $lockedMaster->id]);

            Lead::query()
                ->where('converted_organization_id', $lockedLosing->id)
                ->update(['converted_organization_id' => $lockedMaster->id]);

            $reassignedCounts['opportunities'] = Opportunity::query()
                ->where('organization_id', $lockedLosing->id)
                ->update(['organization_id' => $lockedMaster->id]);

            if ($losingCustomer && ! $masterCustomer) {
                $losingCustomer->update(['organization_id' => $lockedMaster->id]);
                $reassignedCounts['customers'] = 1;
            } else {
                $reassignedCounts['customers'] = 0;
            }

            // Reassign related activities
            $reassignedCounts['activities'] = Activity::query()
                ->where('related_type', CrmEntityType::Organization)
                ->where('related_id', $lockedLosing->id)
                ->update(['related_id' => $lockedMaster->id]);

            // Reassign activity links
            $links = ActivityLink::query()->where('organization_id', $lockedLosing->id)->get();
            foreach ($links as $link) {
                $exists = ActivityLink::query()
                    ->where('activity_id', $link->activity_id)
                    ->where('organization_id', $lockedMaster->id)
                    ->exists();

                if ($exists) {
                    $link->delete();
                } else {
                    $link->update(['organization_id' => $lockedMaster->id]);
                }
            }

            // Fill blank fields on master from losing
            $fillableFields = [
                'email',
                'phone',
                'website',
                'industry',
                'city',
                'country',
                'address',
                'legal_name',
                'tax_identifier',
            ];

            $updatedMaster = false;
            foreach ($fillableFields as $field) {
                if (empty($lockedMaster->{$field}) && ! empty($lockedLosing->{$field})) {
                    $lockedMaster->{$field} = $lockedLosing->{$field};
                    $updatedMaster = true;
                }
            }

            if (! empty($lockedLosing->notes)) {
                $lockedMaster->notes = trim(($lockedMaster->notes ? $lockedMaster->notes."\n\n" : '')."[Merged from {$lockedLosing->name} ({$lockedLosing->number})]:\n".$lockedLosing->notes);
                $updatedMaster = true;
            }

            if ($updatedMaster) {
                $lockedMaster->save();
            }

            // Save Merge History
            MergeHistory::query()->create([
                'entity_type' => 'organization',
                'master_id' => $lockedMaster->id,
                'merged_id' => $lockedLosing->id,
                'merged_snapshot_json' => $losingSnapshot,
                'reassigned_counts_json' => $reassignedCounts,
                'merged_by_user_id' => $actor->id,
                'reason' => $reason,
            ]);

            // Audit
            $audit = $this->audit ?? app(CrmAuditService::class);
            $audit->record($lockedMaster, 'merged', $actor, [
                'merged_organization_id' => $lockedLosing->id,
                'merged_organization_number' => $lockedLosing->number,
                'reassigned' => $reassignedCounts,
                'reason' => $reason,
            ]);

            // Soft-delete losing record
            $lockedLosing->delete();

            return $lockedMaster->fresh();
        });
    }

    /**
     * Merge $losing contact into $master contact.
     */
    public function mergeContacts(Contact $master, Contact $losing, User $actor, ?string $reason = null): Contact
    {
        if ($master->id === $losing->id) {
            throw ValidationException::withMessages([
                'master' => 'Cannot merge a contact with itself.',
            ]);
        }

        return DB::transaction(function () use ($master, $losing, $actor, $reason) {
            /** @var Contact $lockedMaster */
            $lockedMaster = Contact::query()->lockForUpdate()->findOrFail($master->id);
            /** @var Contact $lockedLosing */
            $lockedLosing = Contact::query()->lockForUpdate()->findOrFail($losing->id);

            // Customer XOR check: reject merging if both have formal individual customer records
            $masterCustomer = Customer::query()->where('contact_id', $lockedMaster->id)->first();
            $losingCustomer = Customer::query()->where('contact_id', $lockedLosing->id)->first();

            if ($masterCustomer && $losingCustomer) {
                throw ValidationException::withMessages([
                    'merge' => 'Both contacts have active formal individual Customer accounts and cannot be merged automatically.',
                ]);
            }

            // Snapshot losing record
            $losingSnapshot = $lockedLosing->toArray();

            // Reassign dependent records
            $reassignedCounts = [];

            $reassignedCounts['leads'] = Lead::query()
                ->where('contact_id', $lockedLosing->id)
                ->update(['contact_id' => $lockedMaster->id]);

            Lead::query()
                ->where('converted_contact_id', $lockedLosing->id)
                ->update(['converted_contact_id' => $lockedMaster->id]);

            $reassignedCounts['opportunities'] = Opportunity::query()
                ->where('primary_contact_id', $lockedLosing->id)
                ->update(['primary_contact_id' => $lockedMaster->id]);

            if ($losingCustomer && ! $masterCustomer) {
                $losingCustomer->update(['contact_id' => $lockedMaster->id]);
                $reassignedCounts['customers'] = 1;
            } else {
                $reassignedCounts['customers'] = 0;
            }

            // Reassign related activities
            $reassignedCounts['activities'] = Activity::query()
                ->where('related_type', CrmEntityType::Contact)
                ->where('related_id', $lockedLosing->id)
                ->update(['related_id' => $lockedMaster->id]);

            // Reassign external attendees
            $reassignedCounts['external_attendees'] = ActivityExternalAttendee::query()
                ->where('contact_id', $lockedLosing->id)
                ->update(['contact_id' => $lockedMaster->id]);

            // Reassign activity links
            $links = ActivityLink::query()->where('contact_id', $lockedLosing->id)->get();
            foreach ($links as $link) {
                $exists = ActivityLink::query()
                    ->where('activity_id', $link->activity_id)
                    ->where('contact_id', $lockedMaster->id)
                    ->exists();

                if ($exists) {
                    $link->delete();
                } else {
                    $link->update(['contact_id' => $lockedMaster->id]);
                }
            }

            // Fill blank fields on master from losing
            $fillableFields = [
                'email',
                'phone',
                'title',
                'department',
                'organization_id',
            ];

            $updatedMaster = false;
            foreach ($fillableFields as $field) {
                if (empty($lockedMaster->{$field}) && ! empty($lockedLosing->{$field})) {
                    $lockedMaster->{$field} = $lockedLosing->{$field};
                    $updatedMaster = true;
                }
            }

            if (! empty($lockedLosing->notes)) {
                $lockedMaster->notes = trim(($lockedMaster->notes ? $lockedMaster->notes."\n\n" : '')."[Merged from {$lockedLosing->first_name} {$lockedLosing->last_name} ({$lockedLosing->number})]:\n".$lockedLosing->notes);
                $updatedMaster = true;
            }

            if ($updatedMaster) {
                $lockedMaster->save();
            }

            // Save Merge History
            MergeHistory::query()->create([
                'entity_type' => 'contact',
                'master_id' => $lockedMaster->id,
                'merged_id' => $lockedLosing->id,
                'merged_snapshot_json' => $losingSnapshot,
                'reassigned_counts_json' => $reassignedCounts,
                'merged_by_user_id' => $actor->id,
                'reason' => $reason,
            ]);

            // Audit
            $audit = $this->audit ?? app(CrmAuditService::class);
            $audit->record($lockedMaster, 'merged', $actor, [
                'merged_contact_id' => $lockedLosing->id,
                'merged_contact_number' => $lockedLosing->number,
                'reassigned' => $reassignedCounts,
                'reason' => $reason,
            ]);

            // Soft-delete losing record
            $lockedLosing->delete();

            return $lockedMaster->fresh();
        });
    }

    /**
     * Merge $losing lead into $master lead.
     */
    public function mergeLeads(Lead $master, Lead $losing, User $actor, ?string $reason = null): Lead
    {
        if ($master->id === $losing->id) {
            throw ValidationException::withMessages([
                'master' => 'Cannot merge a lead with itself.',
            ]);
        }

        return DB::transaction(function () use ($master, $losing, $actor, $reason) {
            /** @var Lead $lockedMaster */
            $lockedMaster = Lead::query()->lockForUpdate()->findOrFail($master->id);
            /** @var Lead $lockedLosing */
            $lockedLosing = Lead::query()->lockForUpdate()->findOrFail($losing->id);

            // Invariant check: reject merging a converted lead into an unconverted lead
            if ($lockedLosing->isConverted() && ! $lockedMaster->isConverted()) {
                throw ValidationException::withMessages([
                    'merge' => 'Cannot merge an already converted lead into an unconverted lead. Select the converted lead as the master or resolve conversions first.',
                ]);
            }

            // If both are converted, check for conflicting destination entities
            if ($lockedLosing->isConverted() && $lockedMaster->isConverted()) {
                if ($lockedMaster->converted_customer_id && $lockedLosing->converted_customer_id && $lockedMaster->converted_customer_id !== $lockedLosing->converted_customer_id) {
                    throw ValidationException::withMessages([
                        'merge' => 'Both leads have been converted to different Customers and cannot be merged.',
                    ]);
                }
                if ($lockedMaster->converted_opportunity_id && $lockedLosing->converted_opportunity_id && $lockedMaster->converted_opportunity_id !== $lockedLosing->converted_opportunity_id) {
                    throw ValidationException::withMessages([
                        'merge' => 'Both leads have been converted to different Opportunities and cannot be merged.',
                    ]);
                }
            }

            // Snapshot losing record
            $losingSnapshot = $lockedLosing->toArray();
            $reassignedCounts = [];

            // 1. Reassign opportunities
            $reassignedCounts['opportunities'] = Opportunity::query()
                ->where('lead_id', $lockedLosing->id)
                ->update(['lead_id' => $lockedMaster->id]);

            // 2. Reassign polymorphic activities
            $reassignedCounts['activities'] = Activity::query()
                ->where('related_type', CrmEntityType::Lead)
                ->where('related_id', $lockedLosing->id)
                ->update(['related_id' => $lockedMaster->id]);

            // 3. Reassign activity links (handle unique key uq_act_link_lead: activity_id, lead_id)
            $links = ActivityLink::query()->where('lead_id', $lockedLosing->id)->get();
            $reassignedLinks = 0;
            foreach ($links as $link) {
                $exists = ActivityLink::query()
                    ->where('activity_id', $link->activity_id)
                    ->where('lead_id', $lockedMaster->id)
                    ->exists();

                if ($exists) {
                    $link->delete();
                } else {
                    $link->update(['lead_id' => $lockedMaster->id]);
                    $reassignedLinks++;
                }
            }
            $reassignedCounts['activity_links'] = $reassignedLinks;

            // 4. Reassign activity external attendees
            $reassignedCounts['external_attendees'] = ActivityExternalAttendee::query()
                ->where('lead_id', $lockedLosing->id)
                ->update(['lead_id' => $lockedMaster->id]);

            // 5. Reassign campaign leads (handle unique key: campaign_id, lead_id)
            $campaignLeads = CampaignLead::query()->where('lead_id', $lockedLosing->id)->get();
            $reassignedCampaignLeads = 0;
            foreach ($campaignLeads as $cLead) {
                $exists = CampaignLead::query()
                    ->where('campaign_id', $cLead->campaign_id)
                    ->where('lead_id', $lockedMaster->id)
                    ->exists();

                if ($exists) {
                    $cLead->delete();
                } else {
                    $cLead->update(['lead_id' => $lockedMaster->id]);
                    $reassignedCampaignLeads++;
                }
            }
            $reassignedCounts['campaign_leads'] = $reassignedCampaignLeads;

            // 5b. Reassign linked products (handle unique key: lead_id, product_id)
            $leadProducts = LeadProduct::query()->where('lead_id', $lockedLosing->id)->get();
            $reassignedLeadProducts = 0;
            foreach ($leadProducts as $leadProduct) {
                $exists = LeadProduct::query()
                    ->where('lead_id', $lockedMaster->id)
                    ->where('product_id', $leadProduct->product_id)
                    ->exists();

                if ($exists) {
                    $leadProduct->delete();
                } else {
                    $leadProduct->update(['lead_id' => $lockedMaster->id]);
                    $reassignedLeadProducts++;
                }
            }
            $reassignedCounts['lead_products'] = $reassignedLeadProducts;

            // 6. Reassign campaign attribution touches
            $reassignedCounts['campaign_attribution_touches'] = CampaignAttributionTouch::query()
                ->where('lead_id', $lockedLosing->id)
                ->update(['lead_id' => $lockedMaster->id]);

            // 7. Reassign score history
            $reassignedCounts['score_histories'] = LeadScoreHistory::query()
                ->where('lead_id', $lockedLosing->id)
                ->update(['lead_id' => $lockedMaster->id]);

            // 8. Reassign assignment history
            $reassignedCounts['assignment_histories'] = LeadAssignmentHistory::query()
                ->where('lead_id', $lockedLosing->id)
                ->update(['lead_id' => $lockedMaster->id]);

            // 9. Reassign school records if present
            if (Schema::hasTable('crm_schools')) {
                $reassignedCounts['schools'] = DB::table('crm_schools')
                    ->where('lead_id', $lockedLosing->id)
                    ->update(['lead_id' => $lockedMaster->id]);
            }

            // 10. Reassign ticket meta records if present
            if (Schema::hasTable('crm_ticket_meta')) {
                $reassignedCounts['ticket_meta'] = DB::table('crm_ticket_meta')
                    ->where('lead_id', $lockedLosing->id)
                    ->update(['lead_id' => $lockedMaster->id]);
            }

            // 11. Reassign custom fields (handle unique definition_id, entity_type, entity_id)
            if (Schema::hasTable('custom_field_values')) {
                $cfValues = DB::table('custom_field_values')
                    ->where('entity_type', CrmEntityType::Lead->value)
                    ->where('entity_id', $lockedLosing->id)
                    ->get();
                $reassignedCustomFields = 0;
                foreach ($cfValues as $cfVal) {
                    $exists = DB::table('custom_field_values')
                        ->where('entity_type', CrmEntityType::Lead->value)
                        ->where('entity_id', $lockedMaster->id)
                        ->where('definition_id', $cfVal->definition_id)
                        ->exists();

                    if ($exists) {
                        DB::table('custom_field_values')->where('id', $cfVal->id)->delete();
                    } else {
                        DB::table('custom_field_values')->where('id', $cfVal->id)->update(['entity_id' => $lockedMaster->id]);
                        $reassignedCustomFields++;
                    }
                }
                $reassignedCounts['custom_fields'] = $reassignedCustomFields;
            }

            // 12. Fill missing fields on master from losing
            $fillableFields = [
                'email',
                'phone',
                'company_name',
                'title',
                'source_id',
                'organization_id',
                'contact_id',
                'customer_id',
                'owner_id',
                'assigned_to_id',
                'requirements',
                'qualification_notes',
                'disqualification_reason',
                'expected_close_date',
                'budget_amount',
                'budget_min',
                'budget_max',
                'budget_currency',
                'first_touch_campaign_id',
                'last_touch_campaign_id',
                'conversion_campaign_id',
                'converted_customer_id',
                'converted_opportunity_id',
                'converted_contact_id',
                'converted_organization_id',
            ];

            $updatedMaster = false;
            foreach ($fillableFields as $field) {
                if (empty($lockedMaster->{$field}) && ! empty($lockedLosing->{$field})) {
                    $lockedMaster->{$field} = $lockedLosing->{$field};
                    $updatedMaster = true;
                }
            }

            // Fill scoring attributes if missing on master
            if (empty($lockedMaster->numerical_score) && ! empty($lockedLosing->numerical_score)) {
                $lockedMaster->numerical_score = $lockedLosing->numerical_score;
                $lockedMaster->score_badge = $lockedLosing->score_badge;
                $lockedMaster->score_source = $lockedLosing->score_source;
                $lockedMaster->score_override_reason = $lockedLosing->score_override_reason;
                $updatedMaster = true;
            }

            // Response & contact timestamps
            if (empty($lockedMaster->first_response_at) && ! empty($lockedLosing->first_response_at)) {
                $lockedMaster->first_response_at = $lockedLosing->first_response_at;
                $lockedMaster->first_response_by = $lockedLosing->first_response_by;
                $lockedMaster->first_response_time_minutes = $lockedLosing->first_response_time_minutes;
                $updatedMaster = true;
            }

            if (empty($lockedMaster->first_contacted_at) && ! empty($lockedLosing->first_contacted_at)) {
                $lockedMaster->first_contacted_at = $lockedLosing->first_contacted_at;
                $updatedMaster = true;
            } elseif (! empty($lockedMaster->first_contacted_at) && ! empty($lockedLosing->first_contacted_at)) {
                if ($lockedLosing->first_contacted_at->lt($lockedMaster->first_contacted_at)) {
                    $lockedMaster->first_contacted_at = $lockedLosing->first_contacted_at;
                    $updatedMaster = true;
                }
            }

            if (empty($lockedMaster->last_contacted_at) && ! empty($lockedLosing->last_contacted_at)) {
                $lockedMaster->last_contacted_at = $lockedLosing->last_contacted_at;
                $updatedMaster = true;
            } elseif (! empty($lockedMaster->last_contacted_at) && ! empty($lockedLosing->last_contacted_at)) {
                if ($lockedLosing->last_contacted_at->gt($lockedMaster->last_contacted_at)) {
                    $lockedMaster->last_contacted_at = $lockedLosing->last_contacted_at;
                    $updatedMaster = true;
                }
            }

            if (empty($lockedMaster->raw_intake) && ! empty($lockedLosing->raw_intake)) {
                $lockedMaster->raw_intake = $lockedLosing->raw_intake;
                $updatedMaster = true;
            }

            if (($lockedMaster->qualification_progress ?? 0) < ($lockedLosing->qualification_progress ?? 0)) {
                $lockedMaster->qualification_progress = $lockedLosing->qualification_progress;
                $updatedMaster = true;
            }

            if (! empty($lockedLosing->notes)) {
                $losingName = $lockedLosing->fullName() ?: ($lockedLosing->company_name ?: 'Lead');
                $lockedMaster->notes = trim(($lockedMaster->notes ? $lockedMaster->notes."\n\n" : '')."[Merged from {$losingName} ({$lockedLosing->number})]:\n".$lockedLosing->notes);
                $updatedMaster = true;
            }

            if ($updatedMaster) {
                $lockedMaster->save();
            }

            // 13. Save Merge History
            MergeHistory::query()->create([
                'entity_type' => 'lead',
                'master_id' => $lockedMaster->id,
                'merged_id' => $lockedLosing->id,
                'merged_snapshot_json' => $losingSnapshot,
                'reassigned_counts_json' => $reassignedCounts,
                'merged_by_user_id' => $actor->id,
                'reason' => $reason,
            ]);

            // 14. Audit
            $audit = $this->audit ?? app(CrmAuditService::class);
            $audit->record($lockedMaster, 'merged', $actor, [
                'merged_lead_id' => $lockedLosing->id,
                'merged_lead_number' => $lockedLosing->number,
                'reassigned' => $reassignedCounts,
                'reason' => $reason,
            ]);

            // 15. Soft-delete losing record
            $lockedLosing->delete();

            return $lockedMaster->fresh();
        });
    }
}

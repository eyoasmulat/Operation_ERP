<?php

namespace App\Services\Crm;

use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\ActivityExternalAttendee;
use App\Models\ActivityLink;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\MergeHistory;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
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
}

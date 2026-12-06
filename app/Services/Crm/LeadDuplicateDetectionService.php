<?php

namespace App\Services\Crm;

use App\Models\Contact;
use App\Models\Lead;

/**
 * Single definition of what counts as an exact duplicate on lead intake.
 *
 * Shared by the live duplicate-check endpoint (advisory, client-side) and
 * LeadIntakeService (enforced, server-side) so both cannot drift apart.
 */
class LeadDuplicateDetectionService
{
    /**
     * Exact email/phone matches against existing leads and contacts.
     *
     * Deliberately narrow: email and phone are not globally unique in this CRM
     * (shared inboxes are legitimate), so these are candidates for human review,
     * never grounds for an automatic merge.
     *
     * @param  list<int>  $excludeContactIds
     * @return list<array{field: string, value: string, matched_type: string, matched_id: int, matched_name: string, message: string}>
     */
    public function exactMatches(string $email, string $phone, ?int $excludeLeadId = null, array $excludeContactIds = []): array
    {
        $matches = [];
        $email = trim($email);
        $phone = trim($phone);

        if ($email !== '') {
            $leadMatch = Lead::query()
                ->when($excludeLeadId, fn ($q) => $q->where('id', '!=', $excludeLeadId))
                ->where('email', $email)
                ->first();

            if ($leadMatch) {
                $matches[] = [
                    'field' => 'email',
                    'value' => $email,
                    'matched_type' => 'lead',
                    'matched_id' => (int) $leadMatch->id,
                    'matched_name' => "{$leadMatch->number} ({$leadMatch->fullName()})",
                    'message' => "Another lead with email '{$email}' already exists ({$leadMatch->number}).",
                ];
            }

            $contactMatch = Contact::query()
                ->when($excludeContactIds !== [], fn ($q) => $q->whereNotIn('id', $excludeContactIds))
                ->where('email', $email)
                ->first();

            if ($contactMatch) {
                $matches[] = [
                    'field' => 'email',
                    'value' => $email,
                    'matched_type' => 'contact',
                    'matched_id' => (int) $contactMatch->id,
                    'matched_name' => $contactMatch->fullName(),
                    'message' => "A contact with email '{$email}' already exists ({$contactMatch->fullName()}).",
                ];
            }
        }

        if ($phone !== '') {
            $leadMatch = Lead::query()
                ->when($excludeLeadId, fn ($q) => $q->where('id', '!=', $excludeLeadId))
                ->where('phone', $phone)
                ->first();

            if ($leadMatch) {
                $matches[] = [
                    'field' => 'phone',
                    'value' => $phone,
                    'matched_type' => 'lead',
                    'matched_id' => (int) $leadMatch->id,
                    'matched_name' => "{$leadMatch->number} ({$leadMatch->fullName()})",
                    'message' => "Another lead with phone '{$phone}' already exists ({$leadMatch->number}).",
                ];
            }

            $contactMatch = Contact::query()
                ->when($excludeContactIds !== [], fn ($q) => $q->whereNotIn('id', $excludeContactIds))
                ->where('phone', $phone)
                ->first();

            if ($contactMatch) {
                $matches[] = [
                    'field' => 'phone',
                    'value' => $phone,
                    'matched_type' => 'contact',
                    'matched_id' => (int) $contactMatch->id,
                    'matched_name' => $contactMatch->fullName(),
                    'message' => "A contact with phone '{$phone}' already exists ({$contactMatch->fullName()}).",
                ];
            }
        }

        return $matches;
    }
}

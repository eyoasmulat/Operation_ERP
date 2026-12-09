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
    /** @var array<string, list<Lead>>|null */
    private ?array $leadsByEmail = null;

    /** @var array<string, list<Contact>>|null */
    private ?array $contactsByEmail = null;

    /** @var array<string, list<Lead>>|null */
    private ?array $leadsByPhone = null;

    /** @var array<string, list<Contact>>|null */
    private ?array $contactsByPhone = null;

    /**
     * Preload every existing lead/contact matching the given emails and phones.
     *
     * Bulk paths (lead import) call exactMatches once per row; without this index that
     * is four queries per row. Two chunked queries per field make a 5,000-row preview
     * practical while exactMatches keeps its single-definition behaviour.
     *
     * The index only ever contains rows the queries returned, so it can miss a match
     * created after warming — the per-row intake gate still catches that before any
     * lead is written.
     *
     * @param  list<string>  $emails
     * @param  list<string>  $phones
     */
    public function warm(array $emails, array $phones): void
    {
        $this->leadsByEmail = [];
        $this->contactsByEmail = [];
        $this->leadsByPhone = [];
        $this->contactsByPhone = [];

        $emails = $this->uniqueValues($emails);
        $phones = $this->uniqueValues($phones);

        foreach (array_chunk($emails, 500) as $chunk) {
            foreach (Lead::query()->whereIn('email', $chunk)->get() as $lead) {
                $this->leadsByEmail[(string) $lead->email][] = $lead;
            }

            foreach (Contact::query()->whereIn('email', $chunk)->get() as $contact) {
                $this->contactsByEmail[(string) $contact->email][] = $contact;
            }
        }

        foreach (array_chunk($phones, 500) as $chunk) {
            foreach (Lead::query()->whereIn('phone', $chunk)->get() as $lead) {
                $this->leadsByPhone[(string) $lead->phone][] = $lead;
            }

            foreach (Contact::query()->whereIn('phone', $chunk)->get() as $contact) {
                $this->contactsByPhone[(string) $contact->phone][] = $contact;
            }
        }
    }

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
        $indexed = $excludeLeadId === null && $excludeContactIds === [] && $this->leadsByEmail !== null;

        if ($email !== '') {
            $leadMatch = $indexed
                ? ($this->leadsByEmail[$email][0] ?? null)
                : Lead::query()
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

            $contactMatch = $indexed
                ? ($this->contactsByEmail[$email][0] ?? null)
                : Contact::query()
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
            $leadMatch = $indexed
                ? ($this->leadsByPhone[$phone][0] ?? null)
                : Lead::query()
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

            $contactMatch = $indexed
                ? ($this->contactsByPhone[$phone][0] ?? null)
                : Contact::query()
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

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function uniqueValues(array $values): array
    {
        $unique = [];

        foreach ($values as $value) {
            $value = trim((string) $value);

            if ($value !== '') {
                $unique[$value] = true;
            }
        }

        return array_keys($unique);
    }
}

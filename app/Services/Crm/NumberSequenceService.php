<?php

namespace App\Services\Crm;

use App\Services\IdSequenceService;
use InvalidArgumentException;

/**
 * CRM-facing wrapper around the shared IdSequenceService.
 * Call sites keep short entity names (lead, contact, …); settings and config use crm_* keys.
 */
class NumberSequenceService
{
    private const ENTITY_KEYS = [
        'lead' => 'crm_lead',
        'organization' => 'crm_organization',
        'contact' => 'crm_contact',
        'customer' => 'crm_customer',
        'opportunity' => 'crm_opportunity',
        'activity' => 'crm_activity',
        'campaign' => 'crm_campaign',
        'school' => 'crm_school',
        'lead_import' => 'crm_lead_import_batch',
    ];

    public function __construct(private readonly IdSequenceService $ids) {}

    public function next(string $entity): string
    {
        $key = self::ENTITY_KEYS[$entity] ?? null;

        if ($key === null) {
            throw new InvalidArgumentException("Unknown CRM number sequence entity [{$entity}].");
        }

        return $this->ids->next($key);
    }
}

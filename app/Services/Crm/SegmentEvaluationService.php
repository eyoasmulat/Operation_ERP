<?php

namespace App\Services\Crm;

use App\Models\Contact;
use App\Models\CrmSegment;
use App\Models\CrmSegmentMember;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class SegmentEvaluationService
{
    /**
     * Build the scoped Eloquent query for the segment's entity type and rules.
     */
    public function buildQuery(CrmSegment $segment, User $user): Builder
    {
        $query = match ($segment->entity_type) {
            'lead' => Lead::query()->accessibleBy($user, 'crm_leads.view'),
            'contact' => Contact::query()->accessibleBy($user, 'crm_contacts.view'),
            'customer' => Customer::query()->accessibleBy($user, 'crm_customers.view'),
            'organization' => Organization::query()->accessibleBy($user, 'crm_organizations.view'),
            default => throw new InvalidArgumentException("Unsupported segment entity type: {$segment->entity_type}"),
        };

        if ($segment->segment_type === 'static') {
            return $query->whereIn(
                $query->getModel()->getQualifiedKeyName(),
                CrmSegmentMember::query()
                    ->where('segment_id', $segment->id)
                    ->where('entity_type', $segment->entity_type)
                    ->select('entity_id')
            );
        }

        // Dynamic segment rules evaluation
        $rules = (array) ($segment->filter_rules_json ?? []);

        if (! empty($rules['status'])) {
            if (is_array($rules['status'])) {
                $query->whereIn('status', $rules['status']);
            } else {
                $query->where('status', $rules['status']);
            }
        }

        if (! empty($rules['source_id'])) {
            $query->where('source_id', $rules['source_id']);
        }

        if (! empty($rules['campaign_id'])) {
            if ($segment->entity_type === 'lead') {
                $campaignId = $rules['campaign_id'];
                $query->where(function (Builder $q) use ($campaignId) {
                    $q->where('first_touch_campaign_id', $campaignId)
                        ->orWhere('last_touch_campaign_id', $campaignId)
                        ->orWhere('conversion_campaign_id', $campaignId);
                });
            }
        }

        if (! empty($rules['score_badge'])) {
            $query->where('score_badge', $rules['score_badge']);
        }

        if (! empty($rules['industry_id'])) {
            $query->where('industry_id', $rules['industry_id']);
        } elseif (! empty($rules['industry'])) {
            $query->where('industry', $rules['industry']);
        }

        if (! empty($rules['organization_type_id'])) {
            $query->where('organization_type_id', $rules['organization_type_id']);
        } elseif (! empty($rules['organization_type'])) {
            $query->where('organization_type', $rules['organization_type']);
        }

        if (! empty($rules['owner_id'])) {
            $query->where('owner_id', $rules['owner_id']);
        }

        if (! empty($rules['created_from'])) {
            $query->whereDate('created_at', '>=', $rules['created_from']);
        }

        if (! empty($rules['created_to'])) {
            $query->whereDate('created_at', '<=', $rules['created_to']);
        }

        if (! empty($rules['custom_fields'])) {
            if (is_string($rules['custom_fields']) && filled($rules['custom_fields'])) {
                CustomFieldService::applySearch($query, $segment->entity_type, $rules['custom_fields']);
            } elseif (is_array($rules['custom_fields'])) {
                foreach ($rules['custom_fields'] as $term) {
                    if (is_string($term) && filled($term)) {
                        CustomFieldService::applySearch($query, $segment->entity_type, $term);
                    }
                }
            }
        }

        return $query;
    }

    /**
     * Evaluate the segment and return matching records.
     *
     * @return Collection<int, mixed>
     */
    public function evaluate(CrmSegment $segment, User $user, int $limit = 100): Collection
    {
        return $this->buildQuery($segment, $user)->latest()->limit($limit)->get();
    }

    /**
     * Get the count of records currently in the segment.
     */
    public function count(CrmSegment $segment, User $user): int
    {
        return $this->buildQuery($segment, $user)->count();
    }

    /**
     * Synchronize members of a static segment.
     *
     * @param  list<int>  $entityIds
     */
    public function syncStaticMembers(CrmSegment $segment, array $entityIds, User $actor): void
    {
        $existing = CrmSegmentMember::query()
            ->where('segment_id', $segment->id)
            ->where('entity_type', $segment->entity_type)
            ->pluck('entity_id')
            ->all();

        $toAdd = array_diff($entityIds, $existing);
        $toRemove = array_diff($existing, $entityIds);

        if (! empty($toRemove)) {
            CrmSegmentMember::query()
                ->where('segment_id', $segment->id)
                ->where('entity_type', $segment->entity_type)
                ->whereIn('entity_id', $toRemove)
                ->delete();
        }

        foreach ($toAdd as $id) {
            CrmSegmentMember::query()->create([
                'segment_id' => $segment->id,
                'entity_type' => $segment->entity_type,
                'entity_id' => $id,
                'added_by_user_id' => $actor->id,
            ]);
        }
    }
}


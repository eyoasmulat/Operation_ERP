<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeadDuplicateCheckController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        $email = trim((string) $request->query('email', ''));
        $phone = trim((string) $request->query('phone', ''));
        $company = trim((string) $request->query('company', ''));
        $leadId = $request->query('lead_id') ? (int) $request->query('lead_id') : null;
        $excludeLeadId = $request->query('exclude_lead_id') ? (int) $request->query('exclude_lead_id') : $leadId;

        if ($leadId) {
            $currentLead = Lead::query()->find($leadId);
            if ($currentLead) {
                $email = $email !== '' ? $email : (string) ($currentLead->email ?? '');
                $phone = $phone !== '' ? $phone : (string) ($currentLead->phone ?? '');
                $company = $company !== '' ? $company : (string) ($currentLead->company_name ?? '');
                if ($query === '') {
                    $fullName = $currentLead->fullName();
                    $query = $fullName !== '' ? $fullName : (string) ($currentLead->company_name ?? '');
                }
            }
        }

        $results = [];
        $duplicateLeads = [];

        // 1. Search duplicate Leads
        if (strlen($query) >= 2 || strlen($email) >= 2 || strlen($phone) >= 2 || strlen($company) >= 2) {
            $leadQuery = Lead::query()
                ->with(['owner:id,name', 'assignedTo:id,name'])
                ->withCount(['activities', 'opportunities']);

            if ($excludeLeadId) {
                $leadQuery->where('id', '!=', $excludeLeadId);
            }

            $leadQuery->where(function ($q) use ($query, $email, $phone, $company) {
                $hasCondition = false;
                if ($email && strlen($email) >= 2) {
                    $q->orWhere('email', 'like', "%{$email}%");
                    $hasCondition = true;
                }
                if ($phone && strlen($phone) >= 2) {
                    $q->orWhere('phone', 'like', "%{$phone}%");
                    $hasCondition = true;
                }
                if ($company && strlen($company) >= 2) {
                    $q->orWhere('company_name', 'like', "%{$company}%");
                    $hasCondition = true;
                }
                if ($query && strlen($query) >= 2) {
                    $q->orWhere('first_name', 'like', "%{$query}%")
                        ->orWhere('last_name', 'like', "%{$query}%")
                        ->orWhere('number', 'like', "%{$query}%")
                        ->orWhere('company_name', 'like', "%{$query}%");
                    $hasCondition = true;
                }
                if (! $hasCondition) {
                    $q->whereRaw('0 = 1');
                }
            });

            foreach ($leadQuery->limit(10)->get() as $l) {
                $matchReasons = [];
                if ($email && $l->email && str_contains(strtolower($l->email), strtolower($email))) {
                    $matchReasons[] = 'Matching Email';
                }
                if ($phone && $l->phone && str_contains($l->phone, $phone)) {
                    $matchReasons[] = 'Matching Phone';
                }
                if ($company && $l->company_name && str_contains(strtolower($l->company_name), strtolower($company))) {
                    $matchReasons[] = 'Matching Company';
                }
                if ($query && (str_contains(strtolower($l->fullName()), strtolower($query)) || str_contains(strtolower($l->number), strtolower($query)))) {
                    $matchReasons[] = 'Matching Name / Number';
                }

                $leadItem = [
                    'type' => 'lead',
                    'id' => $l->id,
                    'number' => $l->number,
                    'name' => $l->fullName() ?: ($l->company_name ?: 'Unnamed Lead'),
                    'first_name' => $l->first_name,
                    'last_name' => $l->last_name,
                    'email' => $l->email,
                    'phone' => $l->phone,
                    'company_name' => $l->company_name,
                    'title' => $l->title,
                    'status' => $l->status?->value ?? (string) $l->status,
                    'score' => $l->numerical_score,
                    'score_badge' => $l->score_badge,
                    'owner_name' => $l->owner?->name,
                    'assigned_to_name' => $l->assignedTo?->name,
                    'activities_count' => (int) $l->activities_count,
                    'opportunities_count' => (int) $l->opportunities_count,
                    'created_at' => $l->created_at?->toISOString(),
                    'notes' => $l->notes,
                    'match_reasons' => $matchReasons,
                    'label' => "Lead {$l->number}: ".($l->fullName() ?: $l->company_name).' ('.($l->status?->value ?? 'new').')',
                ];

                $duplicateLeads[] = $leadItem;
                $results[] = [
                    'type' => 'lead',
                    'id' => $leadItem['id'],
                    'number' => $leadItem['number'],
                    'name' => $leadItem['name'],
                    'email' => $leadItem['email'],
                    'phone' => $leadItem['phone'],
                    'label' => $leadItem['label'],
                ];
            }

            // 2. Search Contacts
            $contactQuery = Contact::query()->with('organization');
            if ($query) {
                $contactQuery->where(function ($q) use ($query) {
                    $q->where('first_name', 'like', "%{$query}%")
                        ->orWhere('last_name', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%")
                        ->orWhere('phone', 'like', "%{$query}%");
                });
            } else {
                $contactQuery->where(function ($q) use ($email, $phone) {
                    if ($email) {
                        $q->orWhere('email', 'like', "%{$email}%");
                    }
                    if ($phone) {
                        $q->orWhere('phone', 'like', "%{$phone}%");
                    }
                });
            }

            foreach ($contactQuery->limit(5)->get() as $c) {
                $results[] = [
                    'type' => 'contact',
                    'id' => $c->id,
                    'name' => $c->fullName(),
                    'email' => $c->email,
                    'phone' => $c->phone,
                    'organization_id' => $c->organization_id,
                    'organization_name' => $c->organization?->name,
                    'label' => "Contact: {$c->fullName()}".($c->organization ? " ({$c->organization->name})" : '').($c->email ? " — {$c->email}" : ''),
                ];
            }

            // 3. Search Organizations
            $orgQuery = Organization::query();
            if ($query) {
                $orgQuery->where(function ($q) use ($query) {
                    $q->where('name', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%")
                        ->orWhere('website', 'like', "%{$query}%")
                        ->orWhere('phone', 'like', "%{$query}%");
                });
            } else {
                $orgQuery->where(function ($q) use ($company, $email, $phone) {
                    if ($company) {
                        $q->orWhere('name', 'like', "%{$company}%")
                            ->orWhere('website', 'like', "%{$company}%");
                    }
                    if ($email) {
                        $q->orWhere('email', 'like', "%{$email}%");
                    }
                    if ($phone) {
                        $q->orWhere('phone', 'like', "%{$phone}%");
                    }
                });
            }

            foreach ($orgQuery->limit(5)->get() as $org) {
                $results[] = [
                    'type' => 'organization',
                    'id' => $org->id,
                    'name' => $org->name,
                    'email' => $org->email,
                    'phone' => $org->phone,
                    'website' => $org->website,
                    'label' => "Organization: {$org->name}".($org->city ? " ({$org->city})" : '').($org->email ? " — {$org->email}" : ''),
                ];
            }

            // 4. Search Customers
            $customerQuery = Customer::query()->with(['organization', 'contact']);
            if ($query) {
                $customerQuery->where(function ($q) use ($query) {
                    $q->whereHas('organization', fn ($oq) => $oq->where('name', 'like', "%{$query}%"))
                        ->orWhereHas('contact', fn ($cq) => $cq->where('first_name', 'like', "%{$query}%")->orWhere('last_name', 'like', "%{$query}%")->orWhere('email', 'like', "%{$query}%"));
                });
            } else {
                $customerQuery->where(function ($q) use ($company, $email, $phone) {
                    if ($company) {
                        $q->whereHas('organization', fn ($oq) => $oq->where('name', 'like', "%{$company}%"));
                    }
                    if ($email || $phone) {
                        $q->orWhereHas('contact', function ($cq) use ($email, $phone) {
                            if ($email) {
                                $cq->where('email', 'like', "%{$email}%");
                            }
                            if ($phone) {
                                $cq->orWhere('phone', 'like', "%{$phone}%");
                            }
                        });
                    }
                });
            }

            foreach ($customerQuery->limit(5)->get() as $cust) {
                $custName = $cust->party_type === 'organization'
                    ? ($cust->organization?->name ?? 'Organization Customer')
                    : ($cust->contact?->fullName() ?? 'Individual Customer');

                $results[] = [
                    'type' => 'customer',
                    'id' => $cust->id,
                    'party_type' => $cust->party_type,
                    'name' => $custName,
                    'organization_id' => $cust->organization_id,
                    'contact_id' => $cust->contact_id,
                    'label' => "Customer ({$cust->party_type}): {$custName} [#{$cust->number}]",
                ];
            }
        }

        // Exact match check for warning
        $exactMatches = [];
        if ($email) {
            $leadMatch = Lead::query()
                ->when($excludeLeadId, fn ($q) => $q->where('id', '!=', $excludeLeadId))
                ->where('email', $email)
                ->first();
            if ($leadMatch) {
                $exactMatches[] = [
                    'field' => 'email',
                    'value' => $email,
                    'matched_type' => 'lead',
                    'matched_id' => $leadMatch->id,
                    'matched_name' => "{$leadMatch->number} ({$leadMatch->fullName()})",
                    'message' => "Another lead with email '{$email}' already exists ({$leadMatch->number}).",
                ];
            }

            $contactMatch = Contact::query()->where('email', $email)->first();
            if ($contactMatch) {
                $exactMatches[] = [
                    'field' => 'email',
                    'value' => $email,
                    'matched_type' => 'contact',
                    'matched_id' => $contactMatch->id,
                    'matched_name' => $contactMatch->fullName(),
                    'message' => "A contact with email '{$email}' already exists ({$contactMatch->fullName()}).",
                ];
            }
        }
        if ($phone) {
            $leadMatch = Lead::query()
                ->when($excludeLeadId, fn ($q) => $q->where('id', '!=', $excludeLeadId))
                ->where('phone', $phone)
                ->first();
            if ($leadMatch) {
                $exactMatches[] = [
                    'field' => 'phone',
                    'value' => $phone,
                    'matched_type' => 'lead',
                    'matched_id' => $leadMatch->id,
                    'matched_name' => "{$leadMatch->number} ({$leadMatch->fullName()})",
                    'message' => "Another lead with phone '{$phone}' already exists ({$leadMatch->number}).",
                ];
            }

            $contactMatch = Contact::query()->where('phone', $phone)->first();
            if ($contactMatch) {
                $exactMatches[] = [
                    'field' => 'phone',
                    'value' => $phone,
                    'matched_type' => 'contact',
                    'matched_id' => $contactMatch->id,
                    'matched_name' => $contactMatch->fullName(),
                    'message' => "A contact with phone '{$phone}' already exists ({$contactMatch->fullName()}).",
                ];
            }
        }

        return response()->json([
            'results' => $results,
            'duplicate_leads' => $duplicateLeads,
            'exact_matches' => $exactMatches,
        ]);
    }
}

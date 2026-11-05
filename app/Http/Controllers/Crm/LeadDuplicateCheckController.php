<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Customer;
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

        $results = [];

        if (strlen($query) >= 2 || strlen($email) >= 2 || strlen($phone) >= 2 || strlen($company) >= 2) {
            // 1. Search Contacts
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

            // 2. Search Organizations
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

            // 3. Search Customers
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
            'exact_matches' => $exactMatches,
        ]);
    }
}

<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ContactTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Contact::class);

        $organizationId = $request->integer('organization_id') ?: null;

        $contacts = Contact::query()->accessibleBy($request->user(), 'crm_contacts.view')
            ->with(['organization:id,name'])
            ->when($organizationId !== null, fn (Builder $q) => $q->where('organization_id', $organizationId))
            ->orderBy('last_name')
            ->orderBy('first_name');

        $model = new Contact;

        return DataTables::eloquent($contacts)
            ->addColumn('name', fn (Contact $contact) => '<a data-inertia-link href="/crm/contacts/'.e((string) $contact->id).'" class="font-medium text-brand-teal hover:text-brand-teal-hover">'
                .e($contact->fullName()).'</a>')
            ->addColumn('organization', fn (Contact $contact) => $contact->organization?->name ?? '—')
            ->editColumn('title', fn (Contact $contact) => $contact->title ?? '—')
            ->editColumn('email', fn (Contact $contact) => $contact->email ?? '—')
            ->editColumn('phone', fn (Contact $contact) => $contact->phone ?? '—')
            ->addColumn('actions', fn (Contact $contact) => DataTableHtml::actions([
                DataTableHtml::link("/crm/contacts/{$contact->id}/edit", 'Edit'),
            ]))
            ->filterColumn('name', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(phone) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(number) LIKE ?', [$like]);
                });
            })
            ->orderColumn('name', 'last_name $1')
            ->orderColumn('organization', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->organization(), 'name'), $dir))
            ->rawColumns(['name', 'actions'])
            ->only(['name', 'organization', 'title', 'email', 'phone', 'actions'])
            ->toJson();
    }
}

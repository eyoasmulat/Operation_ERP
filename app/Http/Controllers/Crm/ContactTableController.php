<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ContactTableFilterRequest;
use App\Models\Contact;
use App\Services\Crm\ContactTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class ContactTableController extends Controller
{
    public function __invoke(ContactTableFilterRequest $request, ContactTableQuery $tableQuery): JsonResponse
    {
        $this->authorize('viewAny', Contact::class);

        $filters = $request->filters();
        $contacts = $tableQuery->baseQuery($request->user());
        $contacts = $tableQuery->applyFilters($contacts, $filters);
        $model = new Contact;

        return DataTables::eloquent($contacts)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->addColumn('name', fn (Contact $contact) => DataTableHtml::personLink('/crm/contacts/'.$contact->id, $contact->fullName(), $contact->title ?: null))
            ->addColumn('organization', fn (Contact $contact) => $contact->organization?->name ?? '—')
            ->editColumn('email', fn (Contact $contact) => $contact->email ?? '—')
            ->editColumn('phone', fn (Contact $contact) => $contact->phone ?? '—')
            ->addColumn('owner', fn (Contact $contact) => $contact->owner?->name ?? '—')
            ->editColumn('created_at', fn (Contact $contact) => DataTableHtml::shortDate($contact->created_at))
            ->addColumn('actions', fn (Contact $contact) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/contacts/'.$contact->id, 'View contact'),
                DataTableHtml::editLink('/crm/contacts/'.$contact->id.'/edit', 'Edit contact'),
            ]))
            ->filterColumn('name', fn ($query, string $keyword) => $tableQuery->applySearch($query, $keyword))
            ->orderColumn('name', 'last_name $1')
            ->orderColumn('organization', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->organization(), 'name'), $dir))
            ->orderColumn('email', 'email $1')
            ->orderColumn('phone', 'phone $1')
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['name', 'actions'])
            ->only(['name', 'organization', 'email', 'phone', 'owner', 'created_at', 'actions'])
            ->toJson();
    }
}

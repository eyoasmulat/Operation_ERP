<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ContactTableFilterRequest;
use App\Models\Contact;
use App\Services\Crm\ContactTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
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
            ->orderColumn('email', 'email $1')
            ->orderColumn('phone', 'phone $1')
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['name', 'actions'])
            ->only(['name', 'organization', 'email', 'phone', 'owner', 'created_at', 'actions'])
            ->toJson();
    }
}

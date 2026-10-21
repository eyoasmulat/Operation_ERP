<?php

namespace App\Http\Controllers;

use App\Http\Requests\Crm\StoreOpportunityRequest;
use App\Models\Opportunity;
use App\Services\IdSequenceService;
use App\Services\StatusTransitions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OpportunityController extends Controller
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Opportunity::class);

        $labels = $this->statuses->labels('opportunity');
        $term = $request->string('q')->toString();
        $status = $request->string('status')->toString();

        $opportunities = Opportunity::query()
            ->where('owner_id', $request->user()->id)
            ->with('customer.organization:id,name')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.mb_strtolower($term).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(opportunity_number) LIKE ?', [$like]);
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Opportunity $opportunity) => [
                'id' => $opportunity->id,
                'opportunity_number' => $opportunity->opportunity_number,
                'name' => $opportunity->name,
                'customer' => $opportunity->customer->organization->name,
                'amount' => $opportunity->amount,
                'expected_close_date' => $opportunity->expected_close_date?->toDateString(),
                'status' => $opportunity->status,
                'status_label' => $labels[$opportunity->status] ?? $opportunity->status,
            ]);

        return Inertia::render('crm/opportunities/index', [
            'opportunities' => $opportunities,
            'filters' => ['q' => $term, 'status' => $status],
            'statuses' => $labels,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Opportunity::class);

        return Inertia::render('crm/opportunities/create', [
            'customers' => $this->customerOptions($request),
            'preselected_customer_id' => $request->query('customer_id') !== null
                ? (string) $request->integer('customer_id')
                : '',
        ]);
    }

    public function store(StoreOpportunityRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $opportunity = DB::transaction(fn () => Opportunity::create([
            ...$data,
            'opportunity_number' => $this->ids->next('opportunity'),
            'status' => $this->statuses->initial('opportunity'),
            'owner_id' => $request->user()->id,
        ]));

        return redirect()->route('opportunities.show', $opportunity)->with('status', 'Opportunity created.');
    }
    // __PART2__
}

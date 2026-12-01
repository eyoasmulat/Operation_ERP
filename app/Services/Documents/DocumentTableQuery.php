<?php

namespace App\Services\Documents;

use App\Models\BusinessDocument;
use App\Models\BusinessDocumentLink;
use App\Models\User;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class DocumentTableQuery
{
    public function __construct(
        private readonly DocumentAccess $access
    ) {}

    /**
     * @return Builder<BusinessDocument>
     */
    public function baseQuery(User $user): Builder
    {
        return $this->access->visibleTo($user)->with(['owner:id,name', 'unit:id,name'])
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<BusinessDocument>  $query
     * @param  array{
     *     type?: ?string,
     *     category?: ?string,
     *     status?: ?string,
     *     unit?: ?int,
     *     owner?: ?int,
     *     mine?: bool,
     *     awaiting?: bool,
     *     expiring?: bool,
     *     review_due?: bool,
     *     archived_only?: bool,
     *     project?: ?int,
     *     task?: ?int,
     *     ticket?: ?int,
     *     employee?: ?int
     * }  $filters
     * @return Builder<BusinessDocument>
     */
    public function applyFilters(Builder $query, array $filters, User $user): Builder
    {
        $days = (int) config('documents.reminders.expiry_days', 30);
        $reviewDays = (int) config('documents.reminders.review_days', 14);

        if (! empty($filters['archived_only'])) {
            $query->onlyTrashed();
        }

        if (! empty($filters['type'])) {
            $query->where('business_documents.document_type', $filters['type']);
        }

        if (! empty($filters['category'])) {
            $query->where('business_documents.category', $filters['category']);
        }

        if (! empty($filters['status'])) {
            $query->where('business_documents.status', $filters['status']);
        }

        if (! empty($filters['unit'])) {
            $query->where('business_documents.organizational_unit_id', $filters['unit']);
        }

        if (! empty($filters['owner'])) {
            $query->where('business_documents.owner_id', $filters['owner']);
        }

        if (! empty($filters['mine'])) {
            $query->where('business_documents.owner_id', $user->getKey());
        }

        if (! empty($filters['awaiting'])) {
            $query->where('business_documents.status', config('documents.statuses.in_review'))
                ->where('business_documents.reviewer_user_id', $user->getKey());
        }

        if (! empty($filters['expiring'])) {
            $query->whereNotNull('business_documents.expires_on')
                ->whereDate('business_documents.expires_on', '<=', now()->addDays($days)->toDateString());
        }

        if (! empty($filters['review_due'])) {
            $query->whereNotNull('business_documents.review_due_on')
                ->whereDate('business_documents.review_due_on', '<=', now()->addDays($reviewDays)->toDateString());
        }

        foreach (array_keys((array) config('documents.linkable', [])) as $type) {
            if (! empty($filters[$type])) {
                $query->whereIn(
                    'business_documents.id',
                    BusinessDocumentLink::query()
                        ->where('linkable_type', $type)
                        ->where('linkable_id', (int) $filters[$type])
                        ->select('business_document_id')
                );
            }
        }

        return $query;
    }

    /**
     * @param  Builder<BusinessDocument>  $query
     * @return Builder<BusinessDocument>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(business_documents.title) LIKE ?', [$like])
                ->orWhereRaw('LOWER(business_documents.document_number) LIKE ?', [$like])
                ->orWhereRaw('LOWER(business_documents.original_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(business_documents.url) LIKE ?', [$like])
                ->orWhereRaw('LOWER(business_documents.description) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<BusinessDocument>  $query
     * @return Builder<BusinessDocument>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new BusinessDocument;

        return DataTableOrder::apply(
            query: $query,
            column: $column,
            direction: $direction,
            allowedColumns: [
                'id' => 'business_documents.id',
                'title' => 'business_documents.title',
                'document_number' => 'business_documents.document_number',
                'status' => 'business_documents.status',
                'document_type' => 'business_documents.document_type',
                'category' => 'business_documents.category',
                'created_at' => 'business_documents.created_at',
            ],
            defaultColumn: 'business_documents.created_at',
            defaultDirection: 'desc',
            qualify: fn (string $col) => $model->qualifyColumn($col),
        );
    }
}

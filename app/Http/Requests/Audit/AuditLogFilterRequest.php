<?php

namespace App\Http\Requests\Audit;

use App\Services\Audit\AuditLogQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditLogFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('audit_logs.view') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:120'],
            'module' => ['nullable', 'string', 'max:80'],
            'severity' => ['nullable', Rule::in(AuditLogQuery::SEVERITIES)],
            'outcome' => ['nullable', Rule::in(AuditLogQuery::OUTCOMES)],
            'source' => ['nullable', Rule::in(AuditLogQuery::SOURCES)],
            'subject_type' => ['nullable', 'string', 'max:80'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'ip' => ['nullable', 'ip'],
            'request_id' => ['nullable', 'uuid'],
            'batch_uuid' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        $filters = array_filter(
            $this->safe()->except('page'),
            fn ($value) => $value !== null && $value !== '',
        );

        // The table's own search box (DataTables sends search[value]) searches description and event.
        $search = trim((string) $this->input('search.value', ''));

        if (! isset($filters['q']) && $search !== '') {
            $filters['q'] = mb_substr($search, 0, 120);
        }

        return $filters;
    }
}

<?php

namespace App\Http\Requests\Crm;

use App\Enums\LeadStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class LeadTableFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $statusValues = array_map(fn (LeadStatus $s) => $s->value, LeadStatus::cases());
        if (Schema::hasTable('statuses')) {
            $workflowStatuses = DB::table('statuses')
                ->where('type', 'lead')
                ->where('is_active', true)
                ->pluck('key')
                ->all();
            if ($workflowStatuses !== []) {
                $statusValues = array_unique(array_merge($statusValues, $workflowStatuses));
            }
        }

        return [
            'status' => ['nullable', 'string', Rule::in([...$statusValues, 'all', ''])],
            'assignment' => ['nullable', 'string', Rule::in(['all', 'assigned', 'unassigned', ''])],
            'sla_health' => ['nullable', 'string', Rule::in(['all', 'breached', 'stale', ''])],
            'source_id' => ['nullable', 'integer', 'exists:lead_sources,id'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
            'disqualification_reason' => ['nullable', 'string', 'max:100'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
            'format' => ['nullable', 'string', Rule::in(['csv', 'xlsx'])],
            'queue' => ['nullable', 'boolean'],
            'search' => ['nullable'],
            'search.value' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{
     *     status: ?string,
     *     assignment: ?string,
     *     source_id: ?int,
     *     owner_id: ?int,
     *     created_from: ?string,
     *     created_to: ?string
     * }
     */
    public function filters(): array
    {
        $status = trim((string) $this->query('status', ''));
        $assignment = trim((string) $this->query('assignment', ''));
        $slaHealth = trim((string) $this->query('sla_health', ''));

        return [
            'status' => ($status === '' || $status === 'all') ? null : $status,
            'assignment' => ($assignment === '' || $assignment === 'all') ? null : $assignment,
            'sla_health' => ($slaHealth === '' || $slaHealth === 'all') ? null : $slaHealth,
            'source_id' => $this->integer('source_id') ?: null,
            'owner_id' => $this->integer('owner_id') ?: null,
            'organizational_unit_id' => $this->integer('organizational_unit_id') ?: null,
            'disqualification_reason' => $this->query('disqualification_reason') ? (string) $this->query('disqualification_reason') : null,
            'created_from' => $this->query('created_from') ? (string) $this->query('created_from') : null,
            'created_to' => $this->query('created_to') ? (string) $this->query('created_to') : null,
        ];
    }
}

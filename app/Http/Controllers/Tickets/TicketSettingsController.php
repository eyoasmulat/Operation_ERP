<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Lookup;
use App\Models\TicketCategory;
use App\Models\TicketEscalationRule;
use App\Models\TicketFieldDefinition;
use App\Models\TicketSlaPolicy;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TicketSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('tickets/settings/index', [
            'categories' => TicketCategory::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (TicketCategory $c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'scope' => $c->scope,
                    'color' => $c->color,
                    'sort_order' => $c->sort_order,
                    'is_active' => $c->is_active,
                ])->all(),
            'fields' => TicketFieldDefinition::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (TicketFieldDefinition $f) => [
                    'id' => $f->id,
                    'key' => $f->key,
                    'name' => $f->name,
                    'field_type' => $f->field_type,
                    'placeholder' => $f->placeholder,
                    'options' => $f->options ?? [],
                    'is_required' => $f->is_required,
                    'is_filterable' => $f->is_filterable,
                    'show_in_table' => $f->show_in_table,
                    'is_active' => $f->is_active,
                    'sort_order' => $f->sort_order,
                ])->all(),
            'slaPolicies' => TicketSlaPolicy::query()
                ->with('category:id,name')
                ->orderBy('priority')
                ->orderBy('id')
                ->get()
                ->map(fn (TicketSlaPolicy $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'ticket_category_id' => $p->ticket_category_id,
                    'category_name' => $p->category?->name,
                    'priority' => $p->priority,
                    'response_hours' => $p->response_hours,
                    'resolution_hours' => $p->resolution_hours,
                    'is_24_7' => (bool) ($p->is_24_7 ?? true),
                    'is_active' => $p->is_active,
                ])->all(),
            'escalationRules' => TicketEscalationRule::query()
                ->with(['category:id,name', 'notifyUser:id,name'])
                ->orderBy('id')
                ->get()
                ->map(fn (TicketEscalationRule $r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'trigger_type' => $r->trigger_type,
                    'delay_minutes' => $r->delay_minutes,
                    'ticket_category_id' => $r->ticket_category_id,
                    'category_name' => $r->category?->name,
                    'priority' => $r->priority,
                    'severity' => $r->severity,
                    'notify_target' => $r->notify_target,
                    'notify_user_id' => $r->notify_user_id,
                    'notify_user_name' => $r->notifyUser?->name,
                    'is_active' => $r->is_active,
                ])->all(),
            'priorities' => Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'),
            'severities' => Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities'),
            'users' => User::query()->activeWithAnyPermission(['tickets.view', 'tickets.assign', 'tickets.manage_settings', 'bpo_tickets.view_all', 'bpo_tickets.manage'])->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all(),
        ]);
    }

    public function categories(): Response
    {
        return Inertia::render('tickets/categories/index', [
            'categories' => TicketCategory::query()
                ->withCount('tickets')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (TicketCategory $c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'scope' => $c->scope,
                    'color' => $c->color,
                    'sort_order' => $c->sort_order,
                    'is_active' => $c->is_active,
                    'tickets_count' => $c->tickets_count,
                ])->all(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:50', Rule::unique('ticket_categories', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:30'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        TicketCategory::query()->create([
            'code' => $this->categoryCode($data['code'] ?? null, $data['name']),
            'name' => trim($data['name']),
            'scope' => TicketCategory::SCOPE_ALL,
            'color' => $data['color'] ?: 'slate',
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => true,
        ]);

        return back()->with('status', 'Category created.');
    }

    public function updateCategory(Request $request, TicketCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:30'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category->update([
            'name' => trim($data['name']),
            'color' => $data['color'] ?: 'slate',
            'sort_order' => (int) ($data['sort_order'] ?? $category->sort_order),
            'is_active' => $data['is_active'] ?? $category->is_active,
        ]);

        return back()->with('status', 'Category updated.');
    }

    public function storeField(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', Rule::unique('ticket_field_definitions', 'key')],
            'name' => ['required', 'string', 'max:120'],
            'field_type' => ['required', Rule::in(['text', 'textarea', 'number', 'date', 'select', 'phone', 'email', 'boolean'])],
            'placeholder' => ['nullable', 'string', 'max:255'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:120'],
            'is_required' => ['boolean'],
            'is_filterable' => ['boolean'],
            'show_in_table' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        TicketFieldDefinition::query()->create([
            'key' => Str::lower(trim($data['key'])),
            'name' => trim($data['name']),
            'field_type' => $data['field_type'],
            'placeholder' => $data['placeholder'] ?? null,
            'options' => $data['options'] ?? null,
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_filterable' => (bool) ($data['is_filterable'] ?? false),
            'show_in_table' => (bool) ($data['show_in_table'] ?? false),
            'is_active' => true,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return back()->with('status', 'Dynamic field created.');
    }

    public function updateField(Request $request, TicketFieldDefinition $field): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'field_type' => ['required', Rule::in(['text', 'textarea', 'number', 'date', 'select', 'phone', 'email', 'boolean'])],
            'placeholder' => ['nullable', 'string', 'max:255'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:120'],
            'is_required' => ['boolean'],
            'is_filterable' => ['boolean'],
            'show_in_table' => ['boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $field->update([
            'name' => trim($data['name']),
            'field_type' => $data['field_type'],
            'placeholder' => $data['placeholder'] ?? null,
            'options' => $data['options'] ?? null,
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_filterable' => (bool) ($data['is_filterable'] ?? false),
            'show_in_table' => (bool) ($data['show_in_table'] ?? false),
            'is_active' => $data['is_active'] ?? $field->is_active,
            'sort_order' => (int) ($data['sort_order'] ?? $field->sort_order),
        ]);

        return back()->with('status', 'Dynamic field updated.');
    }

    public function storeSlaPolicy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'ticket_category_id' => ['nullable', 'integer', Rule::exists('ticket_categories', 'id')],
            'priority' => ['required', Rule::in(Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'))],
            'response_hours' => ['required', 'integer', 'min:1', 'max:8760'],
            'resolution_hours' => ['required', 'integer', 'min:1', 'max:8760'],
            'is_24_7' => ['sometimes', 'boolean'],
        ]);

        $this->assertSlaPolicyIsUnique($data['priority'], $data['ticket_category_id'] ?? null);

        TicketSlaPolicy::query()->create([
            'name' => trim($data['name']),
            'ticket_category_id' => $data['ticket_category_id'] ?? null,
            'priority' => $data['priority'],
            'response_hours' => (int) $data['response_hours'],
            'resolution_hours' => (int) $data['resolution_hours'],
            'is_24_7' => (bool) ($data['is_24_7'] ?? true),
            'is_active' => true,
        ]);

        return back()->with('status', 'SLA policy created.');
    }

    public function updateSlaPolicy(Request $request, TicketSlaPolicy $policy): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'ticket_category_id' => ['nullable', 'integer', Rule::exists('ticket_categories', 'id')],
            'priority' => ['required', Rule::in(Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'))],
            'response_hours' => ['required', 'integer', 'min:1', 'max:8760'],
            'resolution_hours' => ['required', 'integer', 'min:1', 'max:8760'],
            'is_24_7' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $this->assertSlaPolicyIsUnique($data['priority'], $data['ticket_category_id'] ?? null, $policy);

        $policy->update([
            'name' => trim($data['name']),
            'ticket_category_id' => $data['ticket_category_id'] ?? null,
            'priority' => $data['priority'],
            'response_hours' => (int) $data['response_hours'],
            'resolution_hours' => (int) $data['resolution_hours'],
            'is_24_7' => array_key_exists('is_24_7', $data) ? (bool) $data['is_24_7'] : $policy->is_24_7,
            'is_active' => $data['is_active'] ?? $policy->is_active,
        ]);

        return back()->with('status', 'SLA policy updated.');
    }

    public function storeEscalationRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'trigger_type' => ['required', Rule::in([
                TicketEscalationRule::TRIGGER_CRITICAL_CREATED,
                TicketEscalationRule::TRIGGER_RESPONSE_OVERDUE,
                TicketEscalationRule::TRIGGER_RESOLUTION_OVERDUE,
            ])],
            'delay_minutes' => ['nullable', 'integer', 'min:0', 'max:43200'],
            'ticket_category_id' => ['nullable', 'integer', Rule::exists('ticket_categories', 'id')],
            'priority' => ['nullable', Rule::in(Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'))],
            'severity' => ['nullable', Rule::in(Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities'))],
            'notify_target' => ['required', Rule::in([
                TicketEscalationRule::TARGET_OWNER,
                TicketEscalationRule::TARGET_REVIEWER,
                TicketEscalationRule::TARGET_ASSIGNEES,
                TicketEscalationRule::TARGET_UNIT_LEAD,
                TicketEscalationRule::TARGET_SPECIFIC_USER,
            ])],
            'notify_user_id' => ['required_if:notify_target,'.TicketEscalationRule::TARGET_SPECIFIC_USER, 'nullable', 'integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
        ]);

        TicketEscalationRule::query()->create([
            'name' => trim($data['name']),
            'trigger_type' => $data['trigger_type'],
            'delay_minutes' => (int) ($data['delay_minutes'] ?? 0),
            'ticket_category_id' => $data['ticket_category_id'] ?? null,
            'priority' => ($data['priority'] ?? null) ?: null,
            'severity' => ($data['severity'] ?? null) ?: null,
            'notify_target' => $data['notify_target'],
            'notify_user_id' => $data['notify_target'] === TicketEscalationRule::TARGET_SPECIFIC_USER ? ($data['notify_user_id'] ?? null) : null,
            'is_active' => true,
        ]);

        return back()->with('status', 'Escalation rule created.');
    }

    public function updateEscalationRule(Request $request, TicketEscalationRule $rule): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'trigger_type' => ['required', Rule::in([
                TicketEscalationRule::TRIGGER_CRITICAL_CREATED,
                TicketEscalationRule::TRIGGER_RESPONSE_OVERDUE,
                TicketEscalationRule::TRIGGER_RESOLUTION_OVERDUE,
            ])],
            'delay_minutes' => ['nullable', 'integer', 'min:0', 'max:43200'],
            'ticket_category_id' => ['nullable', 'integer', Rule::exists('ticket_categories', 'id')],
            'priority' => ['nullable', Rule::in(Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'))],
            'severity' => ['nullable', Rule::in(Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities'))],
            'notify_target' => ['required', Rule::in([
                TicketEscalationRule::TARGET_OWNER,
                TicketEscalationRule::TARGET_REVIEWER,
                TicketEscalationRule::TARGET_ASSIGNEES,
                TicketEscalationRule::TARGET_UNIT_LEAD,
                TicketEscalationRule::TARGET_SPECIFIC_USER,
            ])],
            'notify_user_id' => ['required_if:notify_target,'.TicketEscalationRule::TARGET_SPECIFIC_USER, 'nullable', 'integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $rule->update([
            'name' => trim($data['name']),
            'trigger_type' => $data['trigger_type'],
            'delay_minutes' => (int) ($data['delay_minutes'] ?? 0),
            'ticket_category_id' => $data['ticket_category_id'] ?? null,
            'priority' => ($data['priority'] ?? null) ?: null,
            'severity' => ($data['severity'] ?? null) ?: null,
            'notify_target' => $data['notify_target'],
            'notify_user_id' => $data['notify_target'] === TicketEscalationRule::TARGET_SPECIFIC_USER ? ($data['notify_user_id'] ?? null) : null,
            'is_active' => $data['is_active'] ?? $rule->is_active,
        ]);

        return back()->with('status', 'Escalation rule updated.');
    }

    private function categoryCode(?string $code, string $name): string
    {
        $base = Str::upper(Str::slug(trim($code ?: $name), '_')) ?: 'CATEGORY';
        $base = Str::limit($base, 44, '');
        $candidate = $base;
        $suffix = 2;

        while (TicketCategory::query()->where('code', $candidate)->exists()) {
            $candidate = $base.'_'.$suffix++;
        }

        return $candidate;
    }

    /**
     * A database unique key cannot cover the default (null category) policy, so uniqueness
     * of the priority and category pair is enforced here.
     */
    private function assertSlaPolicyIsUnique(string $priority, ?int $categoryId, ?TicketSlaPolicy $ignore = null): void
    {
        $exists = TicketSlaPolicy::query()
            ->where('priority', $priority)
            ->when(
                $categoryId === null,
                fn ($q) => $q->whereNull('ticket_category_id'),
                fn ($q) => $q->where('ticket_category_id', $categoryId),
            )
            ->when($ignore !== null, fn ($q) => $q->whereKeyNot($ignore->getKey()))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'priority' => 'An SLA policy already exists for this priority and category.',
            ]);
        }
    }
}

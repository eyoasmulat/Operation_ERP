<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Lookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LookupController extends Controller
{
    public const TYPES = [
        'lead_sources' => [
            'label' => 'Lead Sources',
            'group' => 'crm',
            'has_behavioral_flags' => false,
            'table' => 'lead_sources',
        ],
        'lead_statuses' => [
            'label' => 'Lead Statuses',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal', 'is_converted'],
        ],
        'customer_account_statuses' => [
            'label' => 'Customer Account Statuses',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal'],
        ],
        'organization_types' => [
            'label' => 'Organization Types',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'industries' => [
            'label' => 'Industries',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'closed_lost_reasons' => [
            'label' => 'Closed Lost Reasons',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'activity_types' => [
            'label' => 'Activity Types',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['requires_due_date', 'requires_start_end', 'counts_as_lead_response'],
        ],
        'activity_statuses' => [
            'label' => 'Activity Statuses',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal'],
        ],
        'document_categories' => [
            'label' => 'Document Categories',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'priorities' => [
            'label' => 'Priorities',
            'group' => 'operations',
            'has_behavioral_flags' => false,
        ],
        'risk_categories' => [
            'label' => 'Risk Categories',
            'group' => 'operations',
            'has_behavioral_flags' => false,
        ],
        'ticket_kinds' => [
            'label' => 'Ticket Kinds',
            'group' => 'operations',
            'has_behavioral_flags' => false,
        ],
        'attendance_statuses' => [
            'label' => 'Attendance Statuses',
            'group' => 'hr',
            'has_behavioral_flags' => false,
        ],
        'commitment_statuses' => [
            'label' => 'Weekly Commitment Statuses',
            'group' => 'operations',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal'],
        ],
    ];

    public function index(Request $request, ?string $type = null): Response
    {
        $this->authorizeAccess($request);

        $type = $type ?: 'lead_sources';
        abort_unless(isset(self::TYPES[$type]), 404);

        $typeMeta = self::TYPES[$type];
        $isLeadSource = $type === 'lead_sources';

        if ($isLeadSource) {
            $items = LeadSource::query()
                ->orderBy('position')
                ->orderBy('name')
                ->get()
                ->map(fn (LeadSource $ls) => [
                    'id' => $ls->id,
                    'code' => $ls->code,
                    'name' => $ls->name,
                    'description' => $ls->description,
                    'color' => $ls->color ?: 'blue',
                    'position' => $ls->position,
                    'is_active' => (bool) $ls->is_active,
                    'is_terminal' => false,
                    'is_converted' => false,
                    'requires_due_date' => false,
                    'requires_start_end' => false,
                    'counts_as_lead_response' => false,
                ]);
        } else {
            $items = Lookup::query()
                ->where('type', $type)
                ->orderBy('position')
                ->orderBy('name')
                ->get()
                ->map(fn (Lookup $l) => [
                    'id' => $l->id,
                    'code' => $l->code,
                    'name' => $l->name,
                    'description' => $l->description,
                    'color' => $l->color ?: 'slate',
                    'position' => $l->position,
                    'is_active' => (bool) $l->is_active,
                    'is_terminal' => (bool) $l->is_terminal,
                    'is_converted' => (bool) $l->is_converted,
                    'requires_due_date' => (bool) $l->requires_due_date,
                    'requires_start_end' => (bool) $l->requires_start_end,
                    'counts_as_lead_response' => (bool) $l->counts_as_lead_response,
                ]);
        }

        return Inertia::render('settings/lookups/index', [
            'type' => $type,
            'typeMeta' => $typeMeta,
            'types' => collect(self::TYPES)->map(fn ($meta, $key) => [
                'key' => $key,
                'label' => $meta['label'],
                'group' => $meta['group'],
            ])->values(),
            'items' => $items,
            'colorPalette' => Lookup::COLOR_PALETTE,
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless(isset(self::TYPES[$type]), 404);

        $isLeadSource = $type === 'lead_sources';

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['nullable', 'string', 'max:32'],
            'is_terminal' => ['nullable', 'boolean'],
            'is_converted' => ['nullable', 'boolean'],
            'requires_due_date' => ['nullable', 'boolean'],
            'requires_start_end' => ['nullable', 'boolean'],
            'counts_as_lead_response' => ['nullable', 'boolean'],
        ]);

        $code = filled($data['code'] ?? null)
            ? Str::slug($data['code'], '_')
            : Str::slug($data['name'], '_');

        $color = filled($data['color'] ?? null)
            ? $data['color']
            : ($isLeadSource ? 'blue' : Lookup::nextAvailableColor($type));

        if ($isLeadSource) {
            $existing = LeadSource::where('code', $code)->first();
            if ($existing !== null) {
                return back()->withErrors(['code' => "A lead source with code '{$code}' already exists."]);
            }

            $maxPos = (int) LeadSource::max('position');
            LeadSource::create([
                'name' => $data['name'],
                'code' => $code,
                'description' => $data['description'] ?? null,
                'color' => $color,
                'position' => $maxPos + 1,
                'is_active' => true,
            ]);
        } else {
            $existing = Lookup::where('type', $type)->where('code', $code)->first();
            if ($existing !== null) {
                return back()->withErrors(['code' => "An item with code '{$code}' already exists for {$type}."]);
            }

            $maxPos = (int) Lookup::where('type', $type)->max('position');
            Lookup::create([
                'type' => $type,
                'code' => $code,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'color' => $color,
                'position' => $maxPos + 1,
                'is_active' => true,
                'is_terminal' => (bool) ($data['is_terminal'] ?? false),
                'is_converted' => (bool) ($data['is_converted'] ?? false),
                'requires_due_date' => (bool) ($data['requires_due_date'] ?? false),
                'requires_start_end' => (bool) ($data['requires_start_end'] ?? false),
                'counts_as_lead_response' => (bool) ($data['counts_as_lead_response'] ?? false),
            ]);

            Lookup::flushCache($type);
        }

        return back()->with('status', 'Lookup item created.');
    }

    public function update(Request $request, string $type, int|string $id): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless(isset(self::TYPES[$type]), 404);

        $isLeadSource = $type === 'lead_sources';

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['nullable', 'string', 'max:32'],
            'is_terminal' => ['nullable', 'boolean'],
            'is_converted' => ['nullable', 'boolean'],
            'requires_due_date' => ['nullable', 'boolean'],
            'requires_start_end' => ['nullable', 'boolean'],
            'counts_as_lead_response' => ['nullable', 'boolean'],
        ]);

        if ($isLeadSource) {
            $item = LeadSource::findOrFail($id);
            $item->update(array_filter([
                'name' => $data['name'] ?? null,
                'description' => array_key_exists('description', $data) ? $data['description'] : null,
                'color' => $data['color'] ?? null,
            ], fn ($v) => $v !== null));
        } else {
            $item = Lookup::where('type', $type)->findOrFail($id);
            $item->update(array_filter([
                'name' => $data['name'] ?? null,
                'description' => array_key_exists('description', $data) ? $data['description'] : null,
                'color' => $data['color'] ?? null,
                'is_terminal' => array_key_exists('is_terminal', $data) ? (bool) $data['is_terminal'] : null,
                'is_converted' => array_key_exists('is_converted', $data) ? (bool) $data['is_converted'] : null,
                'requires_due_date' => array_key_exists('requires_due_date', $data) ? (bool) $data['requires_due_date'] : null,
                'requires_start_end' => array_key_exists('requires_start_end', $data) ? (bool) $data['requires_start_end'] : null,
                'counts_as_lead_response' => array_key_exists('counts_as_lead_response', $data) ? (bool) $data['counts_as_lead_response'] : null,
            ], fn ($v) => $v !== null));

            Lookup::flushCache($type);
        }

        return back()->with('status', 'Lookup item updated.');
    }

    public function reorder(Request $request, string $type): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless(isset(self::TYPES[$type]), 404);

        if (! $request->has('ordered_ids') && $request->has('ids')) {
            $request->merge(['ordered_ids' => $request->input('ids')]);
        }

        $data = $request->validate([
            'ordered_ids' => ['required', 'array'],
            'ordered_ids.*' => ['integer'],
        ]);

        $isLeadSource = $type === 'lead_sources';

        DB::transaction(function () use ($isLeadSource, $type, $data) {
            foreach ($data['ordered_ids'] as $position => $id) {
                if ($isLeadSource) {
                    LeadSource::where('id', $id)->update(['position' => $position]);
                } else {
                    Lookup::where('type', $type)->where('id', $id)->update(['position' => $position]);
                }
            }
        });

        if (! $isLeadSource) {
            Lookup::flushCache($type);
        }

        return back()->with('status', 'Order saved.');
    }

    public function toggle(Request $request, string $type, int|string $id): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless(isset(self::TYPES[$type]), 404);

        $isLeadSource = $type === 'lead_sources';

        if ($isLeadSource) {
            $item = LeadSource::findOrFail($id);
            $item->is_active = ! $item->is_active;
            $item->save();
        } else {
            $item = Lookup::where('type', $type)->findOrFail($id);
            $item->is_active = ! $item->is_active;
            $item->save();

            Lookup::flushCache($type);
        }

        return back()->with('status', 'Item active state updated.');
    }

    public function destroy(Request $request, string $type, int|string $id): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless(isset(self::TYPES[$type]), 404);

        $isLeadSource = $type === 'lead_sources';

        if ($isLeadSource) {
            $item = LeadSource::findOrFail($id);

            $usedCount = Lead::where('source_id', $item->id)->count();
            if ($usedCount > 0) {
                throw ValidationException::withMessages([
                    'lead_source' => "Cannot delete lead source '{$item->name}' because {$usedCount} lead(s) reference it. Deactivate it instead.",
                ]);
            }

            $item->delete();
        } else {
            $item = Lookup::where('type', $type)->findOrFail($id);
            $item->delete();
            Lookup::flushCache($type);
        }

        return back()->with('status', 'Item deleted.');
    }

    private function authorizeAccess(Request $request): void
    {
        $user = $request->user();
        if ($user && ($user->can('crm_settings.view') || $user->can('system_settings.view') || $user->can('workflow.view'))) {
            return;
        }

        abort(403);
    }

    private function authorizeManage(Request $request): void
    {
        $user = $request->user();
        if ($user && ($user->can('crm_settings.manage') || $user->can('system_settings.update') || $user->can('workflow.manage'))) {
            return;
        }

        abort(403);
    }
}

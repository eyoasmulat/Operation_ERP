<?php

namespace App\Http\Controllers\Crm;

use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Services\Crm\FollowUpService;
use App\Services\Crm\LeadAssignmentService;
use App\Services\Crm\LeadConversionService;
use App\Services\StatusTransitions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LeadBulkActionController extends Controller
{
    public function bulkAssign(Request $request, LeadAssignmentService $assignmentService): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor && (
                $actor->can('crm_leads.manage') ||
                $actor->can('crm_leads.edit') ||
                $actor->can('crm_leads.assign') ||
                $actor->can('crm_settings.manage')
            ),
            403
        );

        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1'],
            'lead_ids.*' => ['integer', 'exists:leads,id'],
            'new_owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'new_assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $assignmentService->bulkReassign(
            $validated['lead_ids'],
            $validated['new_owner_id'] ?? null,
            $validated['new_assigned_to_id'] ?? null,
            $actor,
            $validated['reason'] ?? 'Bulk reassignment via CRM lead table'
        );

        $reassigned = $result['reassigned'];
        $skipped = $result['skipped'];
        $message = "Successfully reassigned {$reassigned} lead(s).".($skipped > 0 ? " ({$skipped} skipped due to permissions)" : '');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'reassigned_count' => $reassigned,
                'skipped_count' => $skipped,
            ]);
        }

        return back()->with('success', $message);
    }

    public function bulkStatus(Request $request, FollowUpService $followUps): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor && (
                $actor->can('crm_leads.manage') ||
                $actor->can('crm_leads.edit') ||
                $actor->can('crm_leads.update')
            ),
            403
        );

        $workflowStatuses = DB::table('statuses')
            ->where('type', 'lead')
            ->where('is_active', true)
            ->where('key', '!=', 'converted')
            ->pluck('key')
            ->all();

        $statusValues = $workflowStatuses !== []
            ? $workflowStatuses
            : array_values(array_diff(array_map(fn (LeadStatus $s) => $s->value, LeadStatus::cases()), ['converted']));

        $allowedBulkStatuses = $statusValues;

        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1'],
            'lead_ids.*' => ['integer', 'exists:leads,id'],
            'status' => ['required', 'string', Rule::in($allowedBulkStatuses)],
            'disqualification_reason' => ['required_if:status,unqualified', 'nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $newStatusKey = (string) $validated['status'];
        $transitions = app(StatusTransitions::class);
        $updated = 0;
        $skipped = 0;

        foreach ($validated['lead_ids'] as $id) {
            $lead = Lead::query()->find($id);
            if (! $lead || ! $actor->can('update', $lead)) {
                $skipped++;

                continue;
            }

            $fromKey = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;

            // Status transition check
            if ($fromKey !== $newStatusKey) {
                if ($transitions->exists('lead', $newStatusKey)) {
                    if (! $transitions->can('lead', $fromKey, $newStatusKey)) {
                        $skipped++;

                        continue;
                    }
                } else {
                    $fromEnum = $lead->status instanceof LeadStatus ? $lead->status : LeadStatus::tryFrom($fromKey);
                    $toEnum = LeadStatus::tryFrom($newStatusKey);
                    if (! $toEnum || ! $fromEnum || ! in_array($toEnum, $fromEnum->allowedTransitions(), true)) {
                        $skipped++;

                        continue;
                    }
                }
            }

            // Qualification requirements check
            if ($newStatusKey === LeadStatus::Qualified->value || $newStatusKey === 'qualified') {
                $missingField = false;
                foreach (LeadConversionService::requiredQualificationFields() as $field) {
                    if (blank($lead->{$field})) {
                        $missingField = true;
                        break;
                    }
                }
                if ($missingField) {
                    $skipped++;

                    continue;
                }
            }

            $previous = $fromKey;
            $updateData = ['status' => $newStatusKey];

            if ($newStatusKey === LeadStatus::Unqualified->value || $newStatusKey === 'unqualified') {
                if (! empty($validated['disqualification_reason'])) {
                    $updateData['disqualification_reason'] = $validated['disqualification_reason'];
                }
                if (! empty($validated['reason'])) {
                    $existing = $lead->qualification_notes ? $lead->qualification_notes."\n\n" : '';
                    $prefix = ! empty($validated['disqualification_reason']) ? "[Disqualified: {$validated['disqualification_reason']}]: " : '[Disqualified]: ';
                    $updateData['qualification_notes'] = trim($existing.$prefix.$validated['reason']);
                }
            } elseif ($fromKey === LeadStatus::Unqualified->value && in_array($newStatusKey, [LeadStatus::New->value, LeadStatus::Contacted->value, LeadStatus::Qualified->value], true)) {
                $existing = $lead->qualification_notes ? $lead->qualification_notes."\n\n" : '';
                $updateData['qualification_notes'] = trim($existing."[Re-opened to {$newStatusKey}]: Re-opened from nurture queue by {$actor->name}");
            }

            $lead->update($updateData);

            if ($previous !== $newStatusKey) {
                $followUps->scheduleFor($lead, 'status:'.$newStatusKey, $actor);
            }

            $updated++;
        }

        $statusLabel = ucfirst(str_replace('_', ' ', $newStatusKey));
        $message = "Successfully updated {$updated} lead(s) to {$statusLabel}.".($skipped > 0 ? " ({$skipped} skipped due to workflow rules or permissions)" : '');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'updated_count' => $updated,
                'skipped_count' => $skipped,
            ]);
        }

        return back()->with('success', $message);
    }
}

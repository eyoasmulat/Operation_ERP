<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;

final class DocumentComplianceReport extends Report
{
    public function key(): string
    {
        return 'document-compliance';
    }

    public function title(): string
    {
        return 'Controlled Document Compliance & Review Due';
    }

    public function description(): string
    {
        return 'Monitors controlled business policies, SOPs, approval workflows, upcoming review/expiry deadlines, and confidentiality status.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['documents.view'];
    }

    public function defaultPreset(): string
    {
        return 'all';
    }

    public function filters(): array
    {
        return [
            'period',
            'unit',
            'user',
            'document_status',
            'confidentiality',
        ];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $today = $ctx->todayDate();
        $now = now();
        $cap = (int) config('reports.aggregate_limit', 50000);

        $query = $this->queries($ctx)->documents()
            ->leftJoin('organizational_units', 'organizational_units.id', '=', 'business_documents.organizational_unit_id')
            ->select([
                'business_documents.id',
                'business_documents.document_number',
                'business_documents.title',
                'business_documents.category',
                'business_documents.status',
                'business_documents.confidentiality',
                'business_documents.owner_id',
                'business_documents.current_version',
                'business_documents.review_due_on',
                'business_documents.expires_on',
                'business_documents.submitted_at',
                'business_documents.decided_at',
                'business_documents.created_at',
                'organizational_units.name as unit_name',
            ]);

        if ($ctx->hasPeriod()) {
            $query->where('business_documents.created_at', '>=', $ctx->fromTs())
                ->where('business_documents.created_at', '<=', $ctx->toTs());
        }

        if ($ctx->documentStatus !== null) {
            if ($ctx->documentStatus === 'review_due') {
                $query->whereNotNull('business_documents.review_due_on')
                    ->whereBetween('business_documents.review_due_on', [$today, Carbon::parse($today)->addDays(30)->toDateString()]);
            } else {
                $query->where('business_documents.status', $ctx->documentStatus);
            }
        }

        if ($ctx->confidentiality !== null) {
            $query->where('business_documents.confidentiality', $ctx->confidentiality);
        }

        $all = $query->orderByDesc('business_documents.created_at')->limit($cap + 1)->get()->take($cap);
        $truncated = $all->count() > $ctx->limit;

        $r = ReportResult::make()->skipSectionCharts();

        if ($all->isEmpty()) {
            $r->card('Active Documents', 0, 'No active controlled documents', 'neutral');
            $r->card('Pending Approval', 0, 'No documents awaiting review', 'neutral');
            $r->card('Review Due (30d)', 0, 'No upcoming reviews due', 'neutral');
            $r->card('Overdue Reviews', 0, 'No documents past review target', 'neutral');
            $r->card('Confidential Documents', 0, 'Strict confidentiality controls', 'neutral');
            $r->card('Total Repository', 0, 'Controlled document volume', 'neutral');

            $r->section('Controlled Business Documents', [
                'document' => 'Document', 'category' => 'Category', 'confidentiality' => 'Confidentiality',
                'status' => 'Status', 'owner' => 'Owner', 'version' => 'Version', 'review_due' => 'Review Due',
                'expires_on' => 'Expires On', 'department' => 'Department',
            ], [], 'No controlled documents match criteria.');

            return $r;
        }

        $users = Support::userNames($all->pluck('owner_id')->filter()->unique());

        $totalDocs = $all->count();
        $activeApproved = 0;
        $pendingApproval = 0;
        $reviewDue30 = 0;
        $overdueReviews = 0;
        $confidentialCount = 0;

        $categoryCounts = [];
        $confidentialityCounts = [];

        foreach ($all as $doc) {
            $st = strtolower((string) $doc->status);
            if ($st === 'approved' || $st === 'active' || $st === 'published') {
                $activeApproved++;
            } elseif ($st === 'submitted' || $st === 'under_review' || $st === 'pending') {
                $pendingApproval++;
            }

            $conf = strtolower((string) ($doc->confidentiality ?: 'internal'));
            if (in_array($conf, ['confidential', 'restricted', 'secret'], true)) {
                $confidentialCount++;
            }
            $confLabel = ucfirst($conf);
            $confidentialityCounts[$confLabel] = ($confidentialityCounts[$confLabel] ?? 0) + 1;

            $cat = (string) ($doc->category ?: 'Policy / Standard');
            $categoryCounts[$cat] = ($categoryCounts[$cat] ?? 0) + 1;

            if ($doc->review_due_on !== null) {
                $days = (int) Carbon::parse($today)->diffInDays(Carbon::parse($doc->review_due_on), false);
                if ($days < 0) {
                    $overdueReviews++;
                } elseif ($days <= 30) {
                    $reviewDue30++;
                }
            }
        }

        $r->card('Active Documents', $activeApproved, 'Approved policies, standards & SOPs', 'good');
        $r->card('Pending Approval', $pendingApproval, 'Awaiting managerial sign-off', $pendingApproval > 0 ? 'warn' : 'neutral');
        $r->card('Review Due (30d)', $reviewDue30, 'Periodic review required within 30d', $reviewDue30 > 0 ? 'warn' : 'good');
        $r->card('Overdue Reviews', $overdueReviews, 'Documents past their review deadline', $overdueReviews > 0 ? 'bad' : 'good');
        $r->card('Confidential Documents', $confidentialCount, 'Strict access control classification', 'neutral');
        $r->card('Total Repository', $totalDocs, 'Total controlled documents in system', 'neutral');

        $catPoints = [];
        foreach ($categoryCounts as $catName => $cnt) {
            $catPoints[] = [
                'key' => strtolower(str_replace(' ', '_', $catName)),
                'label' => $catName,
                'value' => $cnt,
            ];
        }
        $r->chart('Documents by category', $catPoints, 'bar', 'Documents');

        $confPoints = [];
        foreach ($confidentialityCounts as $confName => $cnt) {
            $confPoints[] = [
                'key' => strtolower($confName),
                'label' => $confName,
                'value' => $cnt,
            ];
        }
        $r->chart('Confidentiality tier breakdown', $confPoints, 'donut', 'Documents');

        $rows = $all->take($ctx->limit)->map(function ($doc) use ($users, $today) {
            $reviewStr = '—';
            if ($doc->review_due_on !== null) {
                $days = (int) Carbon::parse($today)->diffInDays(Carbon::parse($doc->review_due_on), false);
                if ($days < 0) {
                    $reviewStr = Support::date($doc->review_due_on).' ('.abs($days).'d overdue)';
                } else {
                    $reviewStr = Support::date($doc->review_due_on).' (in '.$days.'d)';
                }
            }

            return [
                'document' => Support::link($doc->document_number ? $doc->document_number.' · '.$doc->title : $doc->title, '/documents/'.$doc->id),
                'category' => ucfirst((string) ($doc->category ?: 'Policy / Standard')),
                'confidentiality' => ucfirst((string) ($doc->confidentiality ?: 'Internal')),
                'status' => ucfirst((string) ($doc->status ?: 'Draft')),
                'owner' => $doc->owner_id ? ($users[(int) $doc->owner_id] ?? 'User #'.$doc->owner_id) : 'Unassigned',
                'version' => 'v'.($doc->current_version ?: '1.0'),
                'review_due' => $reviewStr,
                'expires_on' => Support::date($doc->expires_on),
                'department' => (string) ($doc->unit_name ?: 'Corporate'),
            ];
        })->all();

        $r->section(
            'Controlled Business Documents',
            [
                'document' => 'Document',
                'category' => 'Category',
                'confidentiality' => 'Confidentiality',
                'status' => 'Status',
                'owner' => 'Owner',
                'version' => 'Version',
                'review_due' => 'Review Due Date',
                'expires_on' => 'Expires On',
                'department' => 'Department',
            ],
            $rows,
            'Controlled organizational documents, confidentiality controls, and periodic review compliance.',
            $truncated
        );

        return $r;
    }
}

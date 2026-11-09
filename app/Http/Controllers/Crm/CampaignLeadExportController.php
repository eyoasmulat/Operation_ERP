<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CampaignLeadTableFilterRequest;
use App\Models\Campaign;
use App\Services\Crm\CampaignLeadExportService;
use App\Services\Crm\CampaignLeadTableQuery;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignLeadExportController extends Controller
{
    public function export(
        Campaign $campaign,
        CampaignLeadTableFilterRequest $request,
        CampaignLeadTableQuery $tableQuery,
        CampaignLeadExportService $exportService
    ): StreamedResponse {
        $this->authorize('view', $campaign);

        $filters = $request->filters();
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : null;
        }
        $sortColumn = $request->query('sort');
        $sortDirection = $request->query('direction', 'desc');
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $tableQuery->baseQuery($campaign);
        $query = $tableQuery->applyFilters($query, $filters);
        $query = $tableQuery->applySearch($query, $search);
        $query = $tableQuery->applyOrder($query, $sortColumn, $sortDirection);

        $filename = 'campaign-'.$campaign->number.'-leads-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }
}

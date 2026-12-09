<?php

namespace App\Http\Controllers\Operations;

use App\Http\Controllers\Controller;
use App\Services\Operations\OperationsCommandService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OperationsCommandController extends Controller
{
    public function __construct(
        private readonly OperationsCommandService $command,
    ) {}

    public function __invoke(Request $request): Response
    {
        $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $unitId = $request->integer('unit_id') ?: null;
        $hasExplicitDates = $request->exists('date_from') || $request->exists('date_to');
        $today = CarbonImmutable::today();

        $rawFrom = $hasExplicitDates
            ? $request->query('date_from')
            : $today->startOfWeek()->toDateString();
        $rawTo = $hasExplicitDates
            ? $request->query('date_to')
            : $today->endOfWeek()->toDateString();

        $dateFrom = is_string($rawFrom) && $rawFrom !== '' ? $rawFrom : null;
        $dateTo = is_string($rawTo) && $rawTo !== '' ? $rawTo : null;

        $radar = $this->command->buildRadar($request->user(), $unitId, $dateFrom, $dateTo);

        return Inertia::render('operations/command', [
            'radar' => $radar,
            'filters' => [
                'unit_id' => $unitId ? (string) $unitId : '',
                'date_from' => $dateFrom ?? '',
                'date_to' => $dateTo ?? '',
            ],
        ]);
    }
}

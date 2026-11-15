<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Services\Tickets\TicketAnalyticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TicketAnalyticsController extends Controller
{
    public function __invoke(Request $request, TicketAnalyticsService $analytics): Response
    {
        $data = $request->validate([
            'period' => ['nullable', 'string', 'in:daily,weekly,monthly,custom,all'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $payload = $analytics->build(
            $request->user(),
            (string) ($data['period'] ?? 'monthly'),
            $data['date_from'] ?? null,
            $data['date_to'] ?? null,
        );

        return Inertia::render('tickets/analytics/index', $payload);
    }
}

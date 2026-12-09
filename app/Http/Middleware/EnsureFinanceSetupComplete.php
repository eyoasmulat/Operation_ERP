<?php

namespace App\Http\Middleware;

use App\Services\Finance\FinanceSetupService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hard redirect guard: while finance foundation data is incomplete, every
 * finance page except the setup wizard and the two pages that can fix the
 * gaps (chart of accounts, fiscal periods) sends the user to the setup
 * checklist. Registered on the finance route group only.
 */
class EnsureFinanceSetupComplete
{
    /** Route names (finance.* prefix) allowed through regardless of setup state. */
    private const ALLOWED = [
        'setup.index',
        'setup.initialize',
        'accounts.index',
        'accounts.data',
        'accounts.store',
        'accounts.update',
        'accounts.deactivate',
        'accounts.activate',
        'fiscal-periods.index',
        'fiscal-periods.update',
        'fiscal-periods.close',
        'fiscal-periods.reopen',
        'fiscal-periods.close-review',
        'fiscal-periods.tax-summary',
        'fiscal-periods.years.store',
        'fiscal-periods.years.close',
        'fiscal-periods.years.reopen',
        'fiscal-periods.years.budgets.index',
        'fiscal-periods.years.budgets.update',
        'fiscal-periods.years.budgets.copy-previous',
    ];

    public function __construct(
        private readonly FinanceSetupService $setup,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(...array_map(
            static fn (string $name): string => 'finance.'.$name,
            self::ALLOWED,
        ))) {
            return $next($request);
        }

        if ($this->setup->isReady()) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'Finance setup is incomplete. Complete the setup checklist first.',
            ], 409);
        }

        return redirect()
            ->route('finance.setup.index')
            ->with('warning', 'Complete the finance setup checklist before using finance features.');
    }
}

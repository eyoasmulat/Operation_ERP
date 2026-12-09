<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceSetupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinanceSetupController extends Controller
{
    public function __construct(
        private readonly FinanceSetupService $setup,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('finance/setup/index', [
            'status' => $this->setup->status(),
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function initialize(Request $request): RedirectResponse
    {
        $result = $this->setup->initialize($request->user());

        $summary = "Finance setup complete: {$result['accounts']} accounts, {$result['tax_types']} tax types, "
            ."{$result['fiscal_years']} fiscal years provisioned.";

        return redirect()
            ->route('finance.setup.index')
            ->with('success', $summary);
    }
}

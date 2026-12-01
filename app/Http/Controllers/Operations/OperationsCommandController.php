<?php

namespace App\Http\Controllers\Operations;

use App\Http\Controllers\Controller;
use App\Services\Operations\OperationsCommandService;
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
        $unitId = $request->integer('unit_id') ?: null;
        $radar = $this->command->buildRadar($request->user(), $unitId);

        return Inertia::render('operations/command', [
            'radar' => $radar,
            'filters' => [
                'unit_id' => $unitId ? (string) $unitId : '',
            ],
        ]);
    }
}

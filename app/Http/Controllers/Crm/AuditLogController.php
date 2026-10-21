<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmAuditLog;
use App\Support\CrmListQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CrmAuditLog::class);

        $query = CrmAuditLog::query()->with('user');
        CrmListQuery::apply(
            $query,
            $request,
            ['action', 'auditable_type'],
            ['created' => 'created_at', 'action' => 'action'],
            'created',
            'desc',
            'action',
        );

        return Inertia::render('crm/settings/audit-logs', [
            'filters' => $request->only(['search', 'status', 'sort', 'direction']),
            'logs' => $query->paginate(25)->withQueryString(),
        ]);
    }
}

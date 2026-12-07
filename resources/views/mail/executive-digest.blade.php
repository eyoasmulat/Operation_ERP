@php
    $currency = (string) ($snapshot['currency'] ?? 'ETB');
    $appUrl = rtrim((string) ($snapshot['app_url'] ?? config('app.url')), '/');
    $headline = $snapshot['headline'] ?? [];
    $rawSections = (array) ($snapshot['sections'] ?? []);
    $charts = $charts ?? [];
    $overallStatus = (string) ($headline['status'] ?? 'healthy');

    // Always enforce Operations first, followed by Finance, Revenue, Approvals.
    $sectionOrder = ['operations', 'finance', 'revenue', 'approvals'];
    $sections = [];
    foreach ($sectionOrder as $orderedKey) {
        if (array_key_exists($orderedKey, $rawSections)) {
            $sections[$orderedKey] = $rawSections[$orderedKey];
        }
    }
    foreach ($rawSections as $extraKey => $extraVal) {
        if (!array_key_exists($extraKey, $sections)) {
            $sections[$extraKey] = $extraVal;
        }
    }

    $statusBadge = match ($overallStatus) {
        'critical' => ['label' => 'ACTION REQUIRED', 'bg' => '#dc2626', 'text' => '#ffffff'],
        'attention' => ['label' => 'NEEDS ATTENTION', 'bg' => '#d97706', 'text' => '#ffffff'],
        default => ['label' => 'ALL SYSTEMS HEALTHY', 'bg' => '#059669', 'text' => '#ffffff'],
    };

    $fmtMoney = static fn ($val, ?string $curr = null): string => number_format((float) $val, 2).' '.($curr ?: $currency);
    $mailMessage = $message ?? null;

    $chartSrc = static function (string $key, string $filename) use ($charts, $mailMessage): ?string {
        if (empty($charts[$key])) {
            return null;
        }
        if ($mailMessage !== null && method_exists($mailMessage, 'embedData')) {
            return $mailMessage->embedData($charts[$key], $filename, 'image/png');
        }

        return 'data:image/png;base64,'.base64_encode($charts[$key]);
    };

    $projectStatusBadge = static function (string $status): array {
        return match ($status) {
            'at_risk' => ['label' => 'AT RISK', 'bg' => '#fee2e2', 'text' => '#991b1b'],
            'on_hold' => ['label' => 'ON HOLD', 'bg' => '#fef3c7', 'text' => '#92400e'],
            'planning', 'draft' => ['label' => strtoupper(str_replace('_', ' ', $status)), 'bg' => '#e0f2fe', 'text' => '#075985'],
            'active', 'in_progress' => ['label' => 'ACTIVE', 'bg' => '#dcfce7', 'text' => '#166534'],
            default => ['label' => strtoupper(str_replace('_', ' ', $status)), 'bg' => '#f1f5f9', 'text' => '#334155'],
        };
    };

    $priorityBadge = static function (string $priority): array {
        return match (strtolower($priority)) {
            'critical' => ['label' => 'CRITICAL', 'bg' => '#fee2e2', 'text' => '#991b1b'],
            'high' => ['label' => 'HIGH', 'bg' => '#ffedd5', 'text' => '#9a3412'],
            'medium' => ['label' => 'MEDIUM', 'bg' => '#e0f2fe', 'text' => '#075985'],
            default => ['label' => strtoupper($priority ?: 'LOW'), 'bg' => '#f1f5f9', 'text' => '#475569'],
        };
    };

    $thStyle = 'padding:10px 12px;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:0.5px;color:#475569;border-bottom:1px solid #cbd5e1;';
    $tdStyle = 'padding:11px 12px;vertical-align:top;font-size:12px;color:#1e293b;';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Executive Awareness Digest</title>
</head>
<body style="margin:0;padding:0;background:#eef3f9;color:#0f172a;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;line-height:1.5;-webkit-font-smoothing:antialiased;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eef3f9;padding:32px 14px;">
    <tr>
        <td align="center">
            <table role="presentation" width="780" cellspacing="0" cellpadding="0" style="max-width:780px;width:100%;">

                {{-- ==================== HERO MASTHEAD CARD ==================== --}}
                <tr>
                    <td>
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#0a2247;background-image:linear-gradient(135deg,#071a38 0%,#123d7a 100%);border-radius:16px;overflow:hidden;box-shadow:0 8px 24px rgba(10,34,71,0.12);">
                            <tr>
                                <td style="padding:30px 34px;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                        <tr>
                                            <td style="vertical-align:top;">
                                                <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:1.8px;text-transform:uppercase;color:#93c5fd;">
                                                    OPERATION ERP · EXECUTIVE BRIEFING
                                                </p>
                                                <h1 style="margin:0;font-size:26px;line-height:1.2;font-weight:800;color:#ffffff;">
                                                    {{ $isTest ? 'Test: Executive Awareness Digest' : 'Executive Awareness Digest' }}
                                                </h1>
                                                <p style="margin:10px 0 0;font-size:13px;color:#cbd5e1;">
                                                    <strong style="color:#ffffff;">{{ $snapshot['report_date'] ?? '' }}</strong>
                                                    &nbsp;·&nbsp; {{ $snapshot['timezone'] ?? '' }}
                                                </p>
                                            </td>
                                            <td align="right" style="vertical-align:top;padding-left:20px;">
                                                <span style="display:inline-block;background:{{ $statusBadge['bg'] }};color:{{ $statusBadge['text'] }};font-size:11px;font-weight:800;letter-spacing:0.9px;padding:7px 14px;border-radius:999px;white-space:nowrap;">
                                                    {{ $statusBadge['label'] }}
                                                </span>
                                                @if($appUrl !== '')
                                                    <div style="margin-top:12px;">
                                                        <a href="{{ $appUrl }}/dashboard" style="display:inline-block;background:rgba(255,255,255,0.15);color:#ffffff;text-decoration:none;font-size:12px;font-weight:700;padding:8px 15px;border-radius:8px;border:1px solid rgba(255,255,255,0.3);white-space:nowrap;">
                                                            Open ERP &rarr;
                                                        </a>
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            @if($isTest)
                                <tr>
                                    <td style="background:#fef3c7;padding:11px 34px;color:#92400e;font-size:12px;font-weight:700;">
                                        TEST MESSAGE — Generated on demand from your saved sections &amp; thresholds. No scheduled run was recorded.
                                    </td>
                                </tr>
                            @endif
                        </table>
                    </td>
                </tr>

                <tr><td height="18" style="font-size:1px;line-height:1px;">&nbsp;</td></tr>

                {{-- ==================== 4-TILE EXECUTIVE KPI STRIP (OPERATIONS FIRST) ==================== --}}
                @php
                    $opsSection = $sections['operations'] ?? null;
                    $activeProjectsCount = $opsSection !== null
                        ? (int) ($opsSection['included_projects_total'] ?? count($opsSection['included_projects'] ?? $opsSection['flagged_projects'] ?? []))
                        : null;
                    $opsFlags = (int) ($headline['ops_red_flags'] ?? 0);
                    $opsColor = $opsFlags === 0 ? '#047857' : ($opsFlags >= 5 ? '#be123c' : '#b45309');

                    $netCash = $headline['net_cash_flow'] ?? null;
                    $netCashColor = $netCash === null ? '#475569' : ($netCash >= 0 ? '#047857' : '#be123c');

                    $revPct = $headline['revenue_achievement_percent'] ?? null;
                    $revColor = $revPct === null ? '#475569' : ($revPct >= 80 ? '#047857' : ($revPct >= 50 ? '#b45309' : '#be123c'));

                    $approvalsTotal = (int) ($headline['pending_approvals'] ?? 0);
                    $approvalsColor = $approvalsTotal === 0 ? '#047857' : '#1d4ed8';
                @endphp
                <tr>
                    <td>
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                            <tr>
                                {{-- 1. Operations & Projects FIRST --}}
                                <td width="25%" style="padding-right:6px;vertical-align:top;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-top:4px solid {{ $opsColor }};border-radius:12px;">
                                        <tr>
                                            <td style="padding:16px 15px;">
                                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#64748b;">Operations</div>
                                                <div style="margin-top:7px;font-size:20px;font-weight:800;color:{{ $opsColor }};">
                                                    {{ $opsSection === null ? '—' : $opsFlags.' flags' }}
                                                </div>
                                                <div style="margin-top:4px;font-size:11px;color:#64748b;">
                                                    {{ $activeProjectsCount === null ? 'Section off' : $activeProjectsCount.' active project(s)' }}
                                                </div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                                {{-- 2. Net Cash --}}
                                <td width="25%" style="padding:0 5px;vertical-align:top;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-top:4px solid {{ $netCashColor }};border-radius:12px;">
                                        <tr>
                                            <td style="padding:16px 15px;">
                                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#64748b;">Net Cash (30d)</div>
                                                <div style="margin-top:7px;font-size:20px;font-weight:800;color:{{ $netCashColor }};">
                                                    @if($netCash === null)
                                                        —
                                                    @else
                                                        {{ $netCash >= 0 ? '+' : '' }}{{ number_format($netCash, 0) }}
                                                    @endif
                                                </div>
                                                <div style="margin-top:4px;font-size:11px;color:#64748b;">{{ $netCash === null ? 'Section off' : $currency }}</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                                {{-- 3. Revenue Target --}}
                                <td width="25%" style="padding:0 5px;vertical-align:top;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-top:4px solid {{ $revColor }};border-radius:12px;">
                                        <tr>
                                            <td style="padding:16px 15px;">
                                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#64748b;">Revenue Target</div>
                                                <div style="margin-top:7px;font-size:20px;font-weight:800;color:{{ $revColor }};">
                                                    {{ $revPct === null ? '—' : number_format($revPct, 1).'%' }}
                                                </div>
                                                <div style="margin-top:4px;font-size:11px;color:#64748b;">{{ $revPct === null ? 'No active batch' : 'Won vs. target' }}</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                                {{-- 4. Approvals --}}
                                <td width="25%" style="padding-left:6px;vertical-align:top;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-top:4px solid {{ $approvalsColor }};border-radius:12px;">
                                        <tr>
                                            <td style="padding:16px 15px;">
                                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#64748b;">Approvals</div>
                                                <div style="margin-top:7px;font-size:20px;font-weight:800;color:{{ $approvalsColor }};">{{ $approvalsTotal }}</div>
                                                <div style="margin-top:4px;font-size:11px;color:#64748b;">{{ $approvalsTotal === 0 ? 'Queue empty' : 'Awaiting sign-off' }}</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- ==================== SECTION CARDS ==================== --}}
                @php $sectionNumber = 0; @endphp
                @forelse($sections as $key => $section)
                    @php
                        $sectionNumber++;
                        $sectionTag = 'Section '.str_pad((string) $sectionNumber, 2, '0', STR_PAD_LEFT);
                    @endphp
                    <tr><td height="24" style="font-size:1px;line-height:1px;">&nbsp;</td></tr>

                    {{-- ===================== 1. OPERATIONS & ACTIVE PROJECTS (FIRST) ===================== --}}
                    @if($key === 'operations')
                        @php
                            $opsChart = $chartSrc('operations_bars', 'operations-bars.png');
                            $projectsList = !empty($section['included_projects'])
                                ? $section['included_projects']
                                : ($section['flagged_projects'] ?? []);
                            $projectsTotal = (int) ($section['included_projects_total'] ?? count($projectsList));
                        @endphp
                        <tr>
                            <td>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-radius:16px;overflow:hidden;">
                                    <tr>
                                        <td style="padding:26px 28px;">
                                            {{-- Section Header --}}
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e2e8f0;padding-bottom:14px;">
                                                <tr>
                                                    <td>
                                                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#2563eb;">{{ $sectionTag }}</div>
                                                        <h2 style="margin:4px 0 0;font-size:20px;font-weight:800;color:#0a2247;">
                                                            {{ config("executive_digest.sections.{$key}", 'Operations & Active Projects') }}
                                                        </h2>
                                                    </td>
                                                    <td align="right" style="vertical-align:bottom;font-size:12px;">
                                                        @if($appUrl !== '')
                                                            <a href="{{ $appUrl }}/operations/command" style="color:#1d4ed8;text-decoration:none;font-weight:700;">Open Command Radar &rarr;</a>
                                                        @endif
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- Operations Snapshot Summary Table --}}
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:18px;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                <tr style="background:#f8fafc;">
                                                    <th align="left" style="{{ $thStyle }}">Operational Area</th>
                                                    <th align="right" style="{{ $thStyle }}">Count</th>
                                                    <th align="left" style="{{ $thStyle }}">Operational Status</th>
                                                </tr>
                                                <tr style="background:#ffffff;">
                                                    <td style="{{ $tdStyle }}font-weight:700;">Included Active Projects</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;">{{ $projectsTotal }}</td>
                                                    <td style="{{ $tdStyle }}color:#475569;">
                                                        {{ (int) ($section['at_risk_projects'] ?? 0) }} at risk · {{ (int) ($section['overdue_projects'] ?? 0) }} past planned end date
                                                    </td>
                                                </tr>
                                                <tr style="background:#f8fafc;border-top:1px solid #e2e8f0;">
                                                    <td style="{{ $tdStyle }}font-weight:700;">Overdue High &amp; Critical Tasks</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ (int) ($section['overdue_high_priority_tasks'] ?? 0) > 0 ? '#be123c' : '#047857' }};">
                                                        {{ (int) ($section['overdue_high_priority_tasks'] ?? 0) }}
                                                    </td>
                                                    <td style="{{ $tdStyle }}color:#475569;">
                                                        {{ (int) ($section['overdue_high_priority_tasks'] ?? 0) === 0 ? 'All high/critical tasks on schedule' : 'Open high/critical deliverables past deadline' }}
                                                    </td>
                                                </tr>
                                                <tr style="background:#ffffff;border-top:1px solid #e2e8f0;">
                                                    <td style="{{ $tdStyle }}font-weight:700;">Open Tickets (Overdue / SLA Breached)</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ ((int) ($section['sla_breached_open_tickets'] ?? 0) + (int) ($section['overdue_open_tickets'] ?? 0)) > 0 ? '#b45309' : '#047857' }};">
                                                        {{ (int) ($section['overdue_open_tickets'] ?? 0) }} / {{ (int) ($section['sla_breached_open_tickets'] ?? 0) }}
                                                    </td>
                                                    <td style="{{ $tdStyle }}color:#475569;">
                                                        {{ (int) ($section['overdue_open_tickets'] ?? 0) }} overdue · {{ (int) ($section['sla_breached_open_tickets'] ?? 0) }} SLA breached
                                                    </td>
                                                </tr>
                                                <tr style="background:#f8fafc;border-top:1px solid #e2e8f0;">
                                                    <td style="{{ $tdStyle }}font-weight:700;">Pending Escalations (&gt; {{ $section['escalation_threshold_hours'] ?? 24 }}h)</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ (int) ($section['pending_escalations'] ?? 0) > 0 ? '#7c3aed' : '#047857' }};">
                                                        {{ (int) ($section['pending_escalations'] ?? 0) }}
                                                    </td>
                                                    <td style="{{ $tdStyle }}color:#475569;">
                                                        {{ (int) ($section['pending_escalations'] ?? 0) === 0 ? 'No stale escalations awaiting review' : 'Submitted escalations awaiting review' }}
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- Operations Bar Chart --}}
                                            @if($opsChart !== null)
                                                <div style="margin-top:20px;text-align:center;border:1px solid #edf2f7;border-radius:12px;padding:12px 8px;background:#ffffff;">
                                                    <img src="{{ $opsChart }}" alt="Operations Exceptions Horizontal Bar Chart" width="680" style="display:block;max-width:100%;height:auto;margin:0 auto;" />
                                                </div>
                                            @endif

                                            {{-- TABLE 1: INCLUDED PROJECTS PORTFOLIO TABLE --}}
                                            <h3 style="margin:26px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#0a2247;">
                                                Included Projects Portfolio ({{ count($projectsList) }}{{ $projectsTotal > count($projectsList) ? ' of '.$projectsTotal : '' }})
                                            </h3>
                                            @if(empty($projectsList))
                                                <p style="margin:0;padding:13px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;color:#475569;font-size:12px;">
                                                    No active projects are currently open.
                                                </p>
                                            @else
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" width="30%" style="{{ $thStyle }}">Project &amp; Unit</th>
                                                        <th align="left" width="18%" style="{{ $thStyle }}">Lead / Owner</th>
                                                        <th align="left" width="16%" style="{{ $thStyle }}">Status</th>
                                                        <th align="left" width="18%" style="{{ $thStyle }}">Progress &amp; Tasks</th>
                                                        <th align="right" width="18%" style="{{ $thStyle }}">Timeline</th>
                                                    </tr>
                                                    @foreach($projectsList as $i => $proj)
                                                        @php
                                                            $pBadge = $projectStatusBadge((string) ($proj['status'] ?? 'active'));
                                                            $pPrio = $priorityBadge((string) ($proj['priority'] ?? 'medium'));
                                                            $pPct = $proj['progress_percent'] ?? null;
                                                            $pBar = $pPct !== null ? min(100, max(4, (int) $pPct)) : 0;
                                                            $tasksDone = (int) ($proj['tasks_done'] ?? 0);
                                                            $tasksTotal = (int) ($proj['tasks_total'] ?? 0);
                                                            $overdueTasks = (int) ($proj['overdue_tasks_count'] ?? 0);
                                                            $daysOver = (int) ($proj['days_overdue'] ?? 0);
                                                            $daysLeft = $proj['days_remaining'] ?? null;
                                                        @endphp
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            {{-- Col 1: Included Project --}}
                                                            <td style="{{ $tdStyle }}">
                                                                @if(!empty($proj['url']))
                                                                    <a href="{{ $proj['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;font-size:13px;">{{ $proj['name'] }}</a>
                                                                @else
                                                                    <strong style="color:#0f172a;font-size:13px;">{{ $proj['name'] }}</strong>
                                                                @endif
                                                                <div style="margin-top:3px;font-size:11px;color:#64748b;">
                                                                    <strong>{{ $proj['project_number'] ?? '' }}</strong> · {{ $proj['unit'] ?? 'General' }}
                                                                </div>
                                                            </td>
                                                            {{-- Col 2: Lead / Owner --}}
                                                            <td style="{{ $tdStyle }}">
                                                                <div style="font-weight:600;color:#0f172a;">{{ $proj['lead'] ?? 'Unassigned' }}</div>
                                                                @if(!empty($proj['owner']) && $proj['owner'] !== ($proj['lead'] ?? null))
                                                                    <div style="margin-top:2px;font-size:11px;color:#64748b;">Owner: {{ $proj['owner'] }}</div>
                                                                @endif
                                                            </td>
                                                            {{-- Col 3: Status & Priority --}}
                                                            <td style="{{ $tdStyle }}">
                                                                <span style="display:inline-block;background:{{ $pBadge['bg'] }};color:{{ $pBadge['text'] }};font-size:10px;font-weight:800;padding:3px 8px;border-radius:999px;white-space:nowrap;">
                                                                    {{ $pBadge['label'] }}
                                                                </span>
                                                                @if(!empty($proj['priority']))
                                                                    <div style="margin-top:4px;">
                                                                        <span style="display:inline-block;background:{{ $pPrio['bg'] }};color:{{ $pPrio['text'] }};font-size:9px;font-weight:700;padding:2px 6px;border-radius:6px;">
                                                                            {{ $pPrio['label'] }}
                                                                        </span>
                                                                    </div>
                                                                @endif
                                                            </td>
                                                            {{-- Col 4: Progress & Tasks --}}
                                                            <td style="{{ $tdStyle }}">
                                                                @if($pPct !== null)
                                                                    <div style="font-weight:800;color:#0f172a;">{{ $pPct }}%</div>
                                                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:4px;background:#e2e8f0;border-radius:999px;overflow:hidden;">
                                                                        <tr>
                                                                            <td width="{{ $pBar }}%" height="6" style="background:{{ $proj['status'] === 'at_risk' ? '#dc2626' : '#2563eb' }};font-size:1px;line-height:1px;">&nbsp;</td>
                                                                            @if($pBar < 100)
                                                                                <td width="{{ 100 - $pBar }}%" height="6" style="background:#e2e8f0;font-size:1px;line-height:1px;">&nbsp;</td>
                                                                            @endif
                                                                        </tr>
                                                                    </table>
                                                                @else
                                                                    <div style="color:#64748b;">No weighted items</div>
                                                                @endif
                                                                <div style="margin-top:4px;font-size:11px;color:#64748b;">
                                                                    {{ $tasksDone }}/{{ $tasksTotal }} tasks
                                                                    @if($overdueTasks > 0)
                                                                        · <strong style="color:#be123c;">{{ $overdueTasks }} overdue</strong>
                                                                    @endif
                                                                </div>
                                                            </td>
                                                            {{-- Col 5: Timeline --}}
                                                            <td align="right" style="{{ $tdStyle }}white-space:nowrap;">
                                                                <div style="font-weight:700;color:#0f172a;">{{ $proj['planned_end_date'] ?? 'No end date' }}</div>
                                                                @if($daysOver > 0)
                                                                    <div style="margin-top:3px;">
                                                                        <span style="display:inline-block;background:#fee2e2;color:#991b1b;font-size:10px;font-weight:800;padding:2px 7px;border-radius:999px;">
                                                                            {{ $daysOver }}d OVERDUE
                                                                        </span>
                                                                    </div>
                                                                @elseif($daysLeft !== null)
                                                                    <div style="margin-top:3px;font-size:11px;color:{{ $daysLeft <= 7 ? '#b45309' : '#047857' }};font-weight:600;">
                                                                        {{ $daysLeft === 0 ? 'Due today' : $daysLeft.'d left' }}
                                                                    </div>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- TABLE 2: OVERDUE HIGH & CRITICAL TASKS --}}
                                            @if(!empty($section['top_overdue_tasks']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#991b1b;">
                                                    Overdue High &amp; Critical Tasks ({{ (int) ($section['overdue_high_priority_tasks'] ?? count($section['top_overdue_tasks'])) }})
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" width="34%" style="{{ $thStyle }}">Task</th>
                                                        <th align="left" width="22%" style="{{ $thStyle }}">Project</th>
                                                        <th align="left" width="18%" style="{{ $thStyle }}">Assignee</th>
                                                        <th align="left" width="12%" style="{{ $thStyle }}">Priority</th>
                                                        <th align="right" width="14%" style="{{ $thStyle }}">Due / Age</th>
                                                    </tr>
                                                    @foreach($section['top_overdue_tasks'] as $i => $task)
                                                        @php $tPrio = $priorityBadge((string) ($task['priority'] ?? 'high')); @endphp
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="{{ $tdStyle }}">
                                                                <a href="{{ $task['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $task['title'] }}</a>
                                                                <div style="margin-top:2px;font-size:11px;color:#64748b;">
                                                                    {{ $task['task_number'] }}
                                                                    @if(!empty($task['status']))
                                                                        · {{ ucwords(str_replace('_', ' ', (string) $task['status'])) }}
                                                                    @endif
                                                                </div>
                                                            </td>
                                                            <td style="{{ $tdStyle }}color:#334155;">{{ $task['project_name'] }}</td>
                                                            <td style="{{ $tdStyle }}font-weight:600;">{{ $task['assignee'] }}</td>
                                                            <td style="{{ $tdStyle }}">
                                                                <span style="display:inline-block;background:{{ $tPrio['bg'] }};color:{{ $tPrio['text'] }};font-size:10px;font-weight:800;padding:2px 7px;border-radius:999px;">
                                                                    {{ $tPrio['label'] }}
                                                                </span>
                                                            </td>
                                                            <td align="right" style="{{ $tdStyle }}white-space:nowrap;">
                                                                <div style="color:#be123c;font-weight:800;">{{ $task['days_overdue'] }}d overdue</div>
                                                                @if(!empty($task['due_date']))
                                                                    <div style="font-size:11px;color:#64748b;">{{ $task['due_date'] }}</div>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- TABLE 3: SLA-BREACHED & OVERDUE TICKETS --}}
                                            @if(!empty($section['top_flagged_tickets']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#9a3412;">
                                                    SLA-Breached &amp; Overdue Tickets
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" width="34%" style="{{ $thStyle }}">Ticket</th>
                                                        <th align="left" width="20%" style="{{ $thStyle }}">Unit</th>
                                                        <th align="left" width="18%" style="{{ $thStyle }}">Owner</th>
                                                        <th align="left" width="14%" style="{{ $thStyle }}">SLA / Priority</th>
                                                        <th align="right" width="14%" style="{{ $thStyle }}">Target</th>
                                                    </tr>
                                                    @foreach($section['top_flagged_tickets'] as $i => $tkt)
                                                        @php $tkPrio = $priorityBadge((string) ($tkt['priority'] ?? 'medium')); @endphp
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="{{ $tdStyle }}">
                                                                <a href="{{ $tkt['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $tkt['title'] }}</a>
                                                                <div style="margin-top:2px;font-size:11px;color:#64748b;">
                                                                    {{ $tkt['ticket_number'] }} · {{ ucwords(str_replace('_', ' ', (string) ($tkt['status'] ?? 'open'))) }}
                                                                </div>
                                                            </td>
                                                            <td style="{{ $tdStyle }}">{{ $tkt['unit'] }}</td>
                                                            <td style="{{ $tdStyle }}font-weight:600;">{{ $tkt['owner'] }}</td>
                                                            <td style="{{ $tdStyle }}">
                                                                @if(!empty($tkt['sla_breached']))
                                                                    <span style="display:inline-block;background:#fee2e2;color:#991b1b;font-size:9px;font-weight:800;padding:2px 6px;border-radius:999px;">SLA BREACHED</span>
                                                                @endif
                                                                <div style="margin-top:3px;">
                                                                    <span style="display:inline-block;background:{{ $tkPrio['bg'] }};color:{{ $tkPrio['text'] }};font-size:9px;font-weight:700;padding:2px 6px;border-radius:6px;">
                                                                        {{ $tkPrio['label'] }}
                                                                    </span>
                                                                </div>
                                                            </td>
                                                            <td align="right" style="{{ $tdStyle }}white-space:nowrap;">
                                                                <div style="font-weight:700;">{{ $tkt['target_resolution_on'] ?? '—' }}</div>
                                                                @if((int) ($tkt['days_overdue'] ?? 0) > 0)
                                                                    <div style="font-size:11px;color:#be123c;font-weight:700;">{{ $tkt['days_overdue'] }}d overdue</div>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- TABLE 4: PENDING ESCALATIONS --}}
                                            @if(!empty($section['top_pending_escalations']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#5b21b6;">
                                                    Pending Escalations (&gt; {{ $section['escalation_threshold_hours'] ?? 24 }}h)
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" width="36%" style="{{ $thStyle }}">Escalation</th>
                                                        <th align="left" width="24%" style="{{ $thStyle }}">Project / Unit</th>
                                                        <th align="left" width="18%" style="{{ $thStyle }}">Submitted By</th>
                                                        <th align="left" width="10%" style="{{ $thStyle }}">Urgency</th>
                                                        <th align="right" width="12%" style="{{ $thStyle }}">Waiting</th>
                                                    </tr>
                                                    @foreach($section['top_pending_escalations'] as $i => $esc)
                                                        @php $ePrio = $priorityBadge((string) ($esc['urgency'] ?? 'high')); @endphp
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="{{ $tdStyle }}">
                                                                <a href="{{ $esc['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $esc['title'] }}</a>
                                                                <div style="margin-top:2px;font-size:11px;color:#64748b;">{{ $esc['escalation_number'] }}</div>
                                                            </td>
                                                            <td style="{{ $tdStyle }}">
                                                                @if(!empty($esc['project_name']))
                                                                    <div style="font-weight:600;">{{ $esc['project_name'] }}</div>
                                                                @endif
                                                                <div style="font-size:11px;color:#64748b;">{{ $esc['unit'] }}</div>
                                                            </td>
                                                            <td style="{{ $tdStyle }}">{{ $esc['submitter'] ?? '—' }}</td>
                                                            <td style="{{ $tdStyle }}">
                                                                <span style="display:inline-block;background:{{ $ePrio['bg'] }};color:{{ $ePrio['text'] }};font-size:9px;font-weight:800;padding:2px 6px;border-radius:999px;">
                                                                    {{ $ePrio['label'] }}
                                                                </span>
                                                            </td>
                                                            <td align="right" style="{{ $tdStyle }}font-weight:800;color:#7c3aed;white-space:nowrap;">{{ $esc['hours_pending'] }}h</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                    {{-- ===================== 2. FINANCE PULSE CARD ===================== --}}
                    @elseif($key === 'finance')
                        @php
                            $cashIn = (float) ($section['cash_in'] ?? 0);
                            $cashOut = (float) ($section['cash_out'] ?? 0);
                            $netCashVal = (float) ($section['net_cash_flow'] ?? ($cashIn - $cashOut));
                            $financeChart = $chartSrc('finance_columns', 'finance-columns.png');
                        @endphp
                        <tr>
                            <td>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-radius:16px;overflow:hidden;">
                                    <tr>
                                        <td style="padding:26px 28px;">
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e2e8f0;padding-bottom:14px;">
                                                <tr>
                                                    <td>
                                                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#2563eb;">{{ $sectionTag }}</div>
                                                        <h2 style="margin:4px 0 0;font-size:20px;font-weight:800;color:#0a2247;">
                                                            {{ config("executive_digest.sections.{$key}", 'Finance Pulse') }}
                                                        </h2>
                                                    </td>
                                                    <td align="right" style="vertical-align:bottom;font-size:12px;color:#64748b;">
                                                        {{ $section['period_start'] ?? '' }} &rarr; {{ $snapshot['report_date'] ?? '' }}
                                                    </td>
                                                </tr>
                                            </table>

                                            @if($financeChart !== null)
                                                <div style="margin-top:20px;text-align:center;border:1px solid #edf2f7;border-radius:12px;padding:12px 8px;background:#ffffff;">
                                                    <img src="{{ $financeChart }}" alt="Finance Cash Flow and Overdue Comparison Chart" width="680" style="display:block;max-width:100%;height:auto;margin:0 auto;" />
                                                </div>
                                            @endif

                                            {{-- TABLE 1: 30-DAY CASH & WORKING CAPITAL SUMMARY TABLE --}}
                                            <h3 style="margin:22px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#0a2247;">
                                                Cash Flow &amp; Working Capital Summary
                                            </h3>
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                <tr style="background:#f1f5f9;">
                                                    <th align="left" style="{{ $thStyle }}">Financial Metric</th>
                                                    <th align="left" style="{{ $thStyle }}">Scope / Volume</th>
                                                    <th align="right" style="{{ $thStyle }}">Amount ({{ $currency }})</th>
                                                </tr>
                                                <tr style="background:#ffffff;">
                                                    <td style="{{ $tdStyle }}font-weight:700;color:#065f46;">Cash Inflows</td>
                                                    <td style="{{ $tdStyle }}color:#64748b;">Last 30 days customer receipts</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:#047857;">{{ $fmtMoney($cashIn) }}</td>
                                                </tr>
                                                <tr style="background:#f8fafc;border-top:1px solid #e2e8f0;">
                                                    <td style="{{ $tdStyle }}font-weight:700;color:#9f1239;">Cash Outflows</td>
                                                    <td style="{{ $tdStyle }}color:#64748b;">Last 30 days vendor bills &amp; paid expenses</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:#be123c;">{{ $fmtMoney($cashOut) }}</td>
                                                </tr>
                                                <tr style="background:#ffffff;border-top:1px solid #e2e8f0;">
                                                    <td style="{{ $tdStyle }}font-weight:800;">Net Cash Flow (30d)</td>
                                                    <td style="{{ $tdStyle }}color:#64748b;">Inflows minus outflows</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ $netCashVal >= 0 ? '#047857' : '#be123c' }};">
                                                        {{ $netCashVal >= 0 ? '+' : '' }}{{ $fmtMoney($netCashVal) }}
                                                    </td>
                                                </tr>
                                                <tr style="background:#f8fafc;border-top:1px solid #e2e8f0;">
                                                    <td style="{{ $tdStyle }}font-weight:700;">Overdue Receivables (AR)</td>
                                                    <td style="{{ $tdStyle }}color:#64748b;">{{ (int) ($section['overdue_ar_count'] ?? 0) }} unpaid customer invoice(s) past due</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ (float) ($section['overdue_ar'] ?? 0) > 0 ? '#b45309' : '#047857' }};">
                                                        {{ $fmtMoney($section['overdue_ar'] ?? 0) }}
                                                    </td>
                                                </tr>
                                                <tr style="background:#ffffff;border-top:1px solid #e2e8f0;">
                                                    <td style="{{ $tdStyle }}font-weight:700;">Overdue Payables (AP)</td>
                                                    <td style="{{ $tdStyle }}color:#64748b;">{{ (int) ($section['overdue_ap_count'] ?? 0) }} unpaid vendor bill(s) past due</td>
                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ (float) ($section['overdue_ap'] ?? 0) > 0 ? '#be123c' : '#047857' }};">
                                                        {{ $fmtMoney($section['overdue_ap'] ?? 0) }}
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- TABLE 2: COST CENTERS BUDGET UTILIZATION TABLE --}}
                                            <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#334155;">
                                                Cost Centers at or Above {{ $section['budget_threshold_percent'] ?? 80 }}% Budget
                                            </h3>
                                            @if(empty($section['cost_centers_near_budget']))
                                                <p style="margin:0;padding:13px 16px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;color:#065f46;font-size:12px;font-weight:600;">
                                                    All cost centers are operating below {{ $section['budget_threshold_percent'] ?? 80 }}% utilization.
                                                </p>
                                            @else
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" width="32%" style="{{ $thStyle }}">Cost Center</th>
                                                        <th align="right" width="18%" style="{{ $thStyle }}">Budget</th>
                                                        <th align="right" width="18%" style="{{ $thStyle }}">Spent</th>
                                                        <th align="right" width="16%" style="{{ $thStyle }}">Remaining</th>
                                                        <th align="right" width="16%" style="{{ $thStyle }}">Utilization</th>
                                                    </tr>
                                                    @foreach($section['cost_centers_near_budget'] as $i => $center)
                                                        @php
                                                            $pct = (float) ($center['utilization_percent'] ?? 0);
                                                            $barColor = $pct >= 100 ? '#dc2626' : '#d97706';
                                                        @endphp
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="{{ $tdStyle }}">
                                                                <div style="font-weight:700;color:#0f172a;">{{ $center['name'] }}</div>
                                                                @if(!empty($center['manager_name']))
                                                                    <div style="margin-top:2px;font-size:11px;color:#64748b;">Manager: {{ $center['manager_name'] }}</div>
                                                                @endif
                                                            </td>
                                                            <td align="right" style="{{ $tdStyle }}">{{ isset($center['annual_budget']) ? $fmtMoney($center['annual_budget']) : '—' }}</td>
                                                            <td align="right" style="{{ $tdStyle }}font-weight:700;">{{ isset($center['actual_expense']) ? $fmtMoney($center['actual_expense']) : '—' }}</td>
                                                            <td align="right" style="{{ $tdStyle }}">{{ isset($center['remaining_budget']) ? $fmtMoney($center['remaining_budget']) : '—' }}</td>
                                                            <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ $barColor }};white-space:nowrap;">{{ number_format($pct, 1) }}%</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- TABLE 3: OVERDUE RECEIVABLES TABLE --}}
                                            @if(!empty($section['top_overdue_invoices']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#9a3412;">
                                                    Overdue Customer Invoices ({{ (int) ($section['overdue_ar_count'] ?? 0) }} · {{ $fmtMoney($section['overdue_ar'] ?? 0) }})
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" style="{{ $thStyle }}">Invoice</th>
                                                        <th align="left" style="{{ $thStyle }}">Customer</th>
                                                        <th align="left" style="{{ $thStyle }}">Due Date</th>
                                                        <th align="right" style="{{ $thStyle }}">Overdue</th>
                                                        <th align="right" style="{{ $thStyle }}">Balance Due</th>
                                                    </tr>
                                                    @foreach($section['top_overdue_invoices'] as $i => $inv)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="{{ $tdStyle }}font-weight:700;">
                                                                <a href="{{ $inv['url'] }}" style="color:#1d4ed8;text-decoration:none;">{{ $inv['invoice_number'] }}</a>
                                                            </td>
                                                            <td style="{{ $tdStyle }}">{{ $inv['customer_name'] }}</td>
                                                            <td style="{{ $tdStyle }}color:#64748b;">{{ $inv['due_date'] ?? '—' }}</td>
                                                            <td align="right" style="{{ $tdStyle }}color:#b45309;font-weight:700;">{{ $inv['days_overdue'] }}d</td>
                                                            <td align="right" style="{{ $tdStyle }}font-weight:800;color:#0f172a;">{{ $fmtMoney($inv['balance_due'], $inv['currency'] ?? null) }}</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- TABLE 4: OVERDUE VENDOR BILLS TABLE --}}
                                            @if(!empty($section['top_overdue_bills']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#991b1b;">
                                                    Overdue Vendor Bills ({{ (int) ($section['overdue_ap_count'] ?? 0) }} · {{ $fmtMoney($section['overdue_ap'] ?? 0) }})
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" style="{{ $thStyle }}">Bill</th>
                                                        <th align="left" style="{{ $thStyle }}">Vendor</th>
                                                        <th align="left" style="{{ $thStyle }}">Due Date</th>
                                                        <th align="right" style="{{ $thStyle }}">Overdue</th>
                                                        <th align="right" style="{{ $thStyle }}">Balance Due</th>
                                                    </tr>
                                                    @foreach($section['top_overdue_bills'] as $i => $bill)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="{{ $tdStyle }}font-weight:700;">
                                                                <a href="{{ $bill['url'] }}" style="color:#1d4ed8;text-decoration:none;">{{ $bill['bill_number'] }}</a>
                                                            </td>
                                                            <td style="{{ $tdStyle }}">{{ $bill['vendor_name'] }}</td>
                                                            <td style="{{ $tdStyle }}color:#64748b;">{{ $bill['due_date'] ?? '—' }}</td>
                                                            <td align="right" style="{{ $tdStyle }}color:#be123c;font-weight:700;">{{ $bill['days_overdue'] }}d</td>
                                                            <td align="right" style="{{ $tdStyle }}font-weight:800;color:#0f172a;">{{ $fmtMoney($bill['balance_due'], $bill['currency'] ?? null) }}</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                    {{-- ===================== 3. REVENUE & PIPELINE CARD ===================== --}}
                    @elseif($key === 'revenue')
                        @php
                            $revDonut = $chartSrc('revenue_donut', 'revenue-donut.png');
                            $pipe = $section['pipeline'] ?? [];
                        @endphp
                        <tr>
                            <td>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-radius:16px;overflow:hidden;">
                                    <tr>
                                        <td style="padding:26px 28px;">
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e2e8f0;padding-bottom:14px;">
                                                <tr>
                                                    <td>
                                                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#2563eb;">{{ $sectionTag }}</div>
                                                        <h2 style="margin:4px 0 0;font-size:20px;font-weight:800;color:#0a2247;">
                                                            {{ config("executive_digest.sections.{$key}", 'Revenue vs. Team Targets') }}
                                                        </h2>
                                                    </td>
                                                    <td align="right" style="vertical-align:bottom;font-size:12px;color:#64748b;">
                                                        {{ $section['target_batch'] ?? 'Commercial & CRM Pipeline' }}
                                                    </td>
                                                </tr>
                                            </table>

                                            @if(empty($section['target_batch']))
                                                <p style="margin:18px 0 0;padding:14px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;color:#475569;font-size:12px;">
                                                    No posted revenue target batch covers {{ $snapshot['report_date'] ?? 'today' }}.
                                                </p>
                                            @else
                                                @if($revDonut !== null)
                                                    <div style="margin-top:18px;text-align:center;border:1px solid #edf2f7;border-radius:12px;padding:12px;background:#ffffff;">
                                                        <img src="{{ $revDonut }}" alt="Revenue Target Attainment Donut Chart" width="180" style="display:block;width:180px;height:180px;margin:0 auto;" />
                                                        <div style="margin-top:6px;font-size:12px;color:#475569;">
                                                            <strong style="color:#0f172a;">{{ (int) ($section['won_count'] ?? 0) }} wins</strong> · {{ $fmtMoney($section['won_revenue'] ?? 0) }} of {{ $fmtMoney($section['target_amount'] ?? 0) }}
                                                        </div>
                                                    </div>
                                                @endif

                                                {{-- TABLE 1: TEAM REVENUE TARGET SCORECARD TABLE --}}
                                                <h3 style="margin:22px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#0a2247;">
                                                    Team Revenue Target Scorecard
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" width="28%" style="{{ $thStyle }}">Team</th>
                                                        <th align="left" width="14%" style="{{ $thStyle }}">Deal Type</th>
                                                        <th align="right" width="20%" style="{{ $thStyle }}">Target</th>
                                                        <th align="right" width="20%" style="{{ $thStyle }}">Won Revenue</th>
                                                        <th align="right" width="8%" style="{{ $thStyle }}">Wins</th>
                                                        <th align="right" width="10%" style="{{ $thStyle }}">Attained</th>
                                                    </tr>
                                                    @foreach(($section['teams'] ?? []) as $i => $team)
                                                        @php
                                                            $tPct = (float) ($team['achievement_percent'] ?? 0);
                                                            $tColor = $tPct >= 80 ? '#047857' : ($tPct >= 50 ? '#1d4ed8' : '#b45309');
                                                        @endphp
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="{{ $tdStyle }}font-weight:700;">{{ $team['name'] }}</td>
                                                            <td style="{{ $tdStyle }}">
                                                                <span style="display:inline-block;background:#e0e7ff;color:#3730a3;font-size:10px;font-weight:700;padding:2px 7px;border-radius:999px;">
                                                                    {{ ucfirst((string) ($team['deal_type'] ?? 'All')) }}
                                                                </span>
                                                            </td>
                                                            <td align="right" style="{{ $tdStyle }}">{{ $fmtMoney($team['target_amount'] ?? 0) }}</td>
                                                            <td align="right" style="{{ $tdStyle }}font-weight:700;">{{ $fmtMoney($team['won_revenue'] ?? 0) }}</td>
                                                            <td align="right" style="{{ $tdStyle }}">{{ (int) ($team['won_count'] ?? 0) }}</td>
                                                            <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ $tColor }};">{{ number_format($tPct, 1) }}%</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- TABLE 2: CRM PIPELINE SUMMARY & OPEN OPPORTUNITIES TABLE --}}
                                            @if(!empty($pipe))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#0a2247;">
                                                    CRM Pipeline Overview ({{ (int) ($pipe['open_deals_count'] ?? 0) }} Open · {{ $fmtMoney($pipe['open_pipeline_value'] ?? 0) }} · {{ (int) ($pipe['new_leads_7d'] ?? 0) }} New Leads 7d)
                                                </h3>
                                                @if(!empty($pipe['top_open_opportunities']))
                                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                        <tr style="background:#f1f5f9;">
                                                            <th align="left" width="28%" style="{{ $thStyle }}">Opportunity</th>
                                                            <th align="left" width="22%" style="{{ $thStyle }}">Account</th>
                                                            <th align="left" width="16%" style="{{ $thStyle }}">Stage</th>
                                                            <th align="left" width="14%" style="{{ $thStyle }}">Owner</th>
                                                            <th align="right" width="20%" style="{{ $thStyle }}">Close &amp; Est. Value</th>
                                                        </tr>
                                                        @foreach($pipe['top_open_opportunities'] as $i => $opp)
                                                            <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                                <td style="{{ $tdStyle }}">
                                                                    <a href="{{ $opp['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $opp['name'] }}</a>
                                                                    <div style="margin-top:2px;font-size:11px;color:#64748b;">{{ $opp['number'] }}</div>
                                                                </td>
                                                                <td style="{{ $tdStyle }}">{{ $opp['account_name'] }}</td>
                                                                <td style="{{ $tdStyle }}">
                                                                    <span style="display:inline-block;background:#eff6ff;color:#1e40af;font-size:10px;font-weight:700;padding:2px 7px;border-radius:999px;">
                                                                        {{ $opp['stage_name'] }}
                                                                    </span>
                                                                    @if($opp['probability'] !== null)
                                                                        <div style="margin-top:2px;font-size:11px;color:#64748b;">{{ (int) $opp['probability'] }}% prob.</div>
                                                                    @endif
                                                                </td>
                                                                <td style="{{ $tdStyle }}">{{ $opp['owner_name'] }}</td>
                                                                <td align="right" style="{{ $tdStyle }}white-space:nowrap;">
                                                                    <div style="font-weight:800;color:#0f172a;">{{ $fmtMoney($opp['estimated_amount'], $opp['currency'] ?? null) }}</div>
                                                                    <div style="margin-top:2px;font-size:11px;color:#64748b;">{{ $opp['expected_close_date'] ?? 'No close date' }}</div>
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </table>
                                                @else
                                                    <p style="margin:0;padding:13px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;color:#475569;font-size:12px;">
                                                        No open CRM opportunities in the pipeline.
                                                    </p>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                    {{-- ===================== 4. PENDING APPROVALS CARD ===================== --}}
                    @elseif($key === 'approvals')
                        @php
                            $approvalsDonut = $chartSrc('approvals_donut', 'approvals-donut.png');
                            $approvalLegend = [
                                ['expense_claims', 'Expense claims', '/finance/expenses?status=submitted', '#2563eb'],
                                ['procurement_requisitions', 'Procurement requisitions', '/procurement/requisitions?status=submitted', '#7c3aed'],
                                ['leave_requests', 'Leave requests', '/leave?status=pending', '#0891b2'],
                                ['weekly_plans', 'Weekly plans', '/weekly-plans?status=submitted', '#059669'],
                                ['business_documents', 'Business documents', '/documents?status=in_review', '#d97706'],
                                ['project_scope_changes', 'Project scope changes', '/projects', '#dc2626'],
                            ];
                        @endphp
                        <tr>
                            <td>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-radius:16px;overflow:hidden;">
                                    <tr>
                                        <td style="padding:26px 28px;">
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e2e8f0;padding-bottom:14px;">
                                                <tr>
                                                    <td>
                                                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#2563eb;">{{ $sectionTag }}</div>
                                                        <h2 style="margin:4px 0 0;font-size:20px;font-weight:800;color:#0a2247;">
                                                            {{ config("executive_digest.sections.{$key}", 'Pending Approvals') }}
                                                        </h2>
                                                    </td>
                                                    <td align="right" style="vertical-align:bottom;font-size:13px;font-weight:800;color:#1d4ed8;">
                                                        {{ (int) ($section['total'] ?? 0) }} total pending
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- Donut Chart + Queue Summary Table --}}
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:20px;">
                                                <tr>
                                                    @if($approvalsDonut !== null)
                                                        <td width="210" align="center" style="vertical-align:middle;padding-right:18px;">
                                                            <img src="{{ $approvalsDonut }}" alt="Pending Approvals Breakdown Donut Chart" width="190" style="display:block;width:190px;height:190px;margin:0 auto;" />
                                                        </td>
                                                    @endif
                                                    <td style="vertical-align:middle;">
                                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                            <tr style="background:#f1f5f9;">
                                                                <th align="left" style="{{ $thStyle }}">Approval Queue</th>
                                                                <th align="right" style="{{ $thStyle }}">Pending</th>
                                                                <th align="right" style="{{ $thStyle }}">Action</th>
                                                            </tr>
                                                            @foreach($approvalLegend as $idx => [$field, $label, $path, $color])
                                                                @php $cnt = (int) ($section[$field] ?? 0); @endphp
                                                                <tr style="border-top:1px solid #e2e8f0;background:{{ $idx % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                                    <td style="{{ $tdStyle }}font-weight:600;">
                                                                        <span style="display:inline-block;width:9px;height:9px;border-radius:3px;background:{{ $color }};margin-right:8px;vertical-align:middle;"></span>
                                                                        {{ $label }}
                                                                    </td>
                                                                    <td align="right" style="{{ $tdStyle }}font-weight:800;color:{{ $cnt > 0 ? $color : '#94a3b8' }};">{{ $cnt }}</td>
                                                                    <td align="right" style="{{ $tdStyle }}white-space:nowrap;">
                                                                        @if($cnt > 0 && $appUrl !== '')
                                                                            <a href="{{ $appUrl.$path }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">Review &rarr;</a>
                                                                        @else
                                                                            <span style="color:#94a3b8;">Clear</span>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </table>
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- TABLE 2: DETAILED ITEMS AWAITING APPROVAL TABLE --}}
                                            @if(!empty($section['items']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#0a2247;">
                                                    Items Awaiting Approval
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                                    <tr style="background:#f1f5f9;">
                                                        <th align="left" width="16%" style="{{ $thStyle }}">Category</th>
                                                        <th align="left" width="34%" style="{{ $thStyle }}">Item &amp; Reference</th>
                                                        <th align="left" width="18%" style="{{ $thStyle }}">Requester</th>
                                                        <th align="left" width="14%" style="{{ $thStyle }}">Submitted</th>
                                                        <th align="right" width="18%" style="{{ $thStyle }}">Value / Detail</th>
                                                    </tr>
                                                    @foreach($section['items'] as $i => $item)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="{{ $tdStyle }}white-space:nowrap;">
                                                                <span style="display:inline-block;background:{{ $item['badge_bg'] ?? '#e2e8f0' }};color:{{ $item['badge_text'] ?? '#334155' }};font-size:10px;font-weight:800;padding:3px 8px;border-radius:999px;text-transform:uppercase;">
                                                                    {{ $item['category_label'] ?? 'Approval' }}
                                                                </span>
                                                            </td>
                                                            <td style="{{ $tdStyle }}">
                                                                <a href="{{ $item['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $item['title'] }}</a>
                                                                <div style="margin-top:2px;font-size:11px;color:#64748b;">{{ $item['reference'] }}</div>
                                                            </td>
                                                            <td style="{{ $tdStyle }}font-weight:600;">{{ $item['requester'] }}</td>
                                                            <td style="{{ $tdStyle }}color:#64748b;white-space:nowrap;">
                                                                <div>{{ $item['submitted_at'] ?? '—' }}</div>
                                                                @if((int) ($item['days_waiting'] ?? 0) > 0)
                                                                    <div style="font-size:11px;color:#b45309;font-weight:700;">{{ $item['days_waiting'] }}d waiting</div>
                                                                @endif
                                                            </td>
                                                            <td align="right" style="{{ $tdStyle }}font-weight:800;color:#0f172a;white-space:nowrap;">
                                                                {{ $item['meta'] }}
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td height="20">&nbsp;</td></tr>
                    <tr>
                        <td style="background:#ffffff;border:1px solid #d7e2f0;border-radius:16px;padding:26px 28px;color:#64748b;font-size:14px;">
                            No report sections are enabled.
                        </td>
                    </tr>
                @endforelse

                {{-- ==================== FOOTER ==================== --}}
                <tr><td height="24" style="font-size:1px;line-height:1px;">&nbsp;</td></tr>
                <tr>
                    <td align="center" style="padding:0 16px 12px;color:#64748b;font-size:12px;line-height:1.6;">
                        Generated automatically by <strong style="color:#334155;">Operation ERP</strong> · Financial amounts are shown in {{ $currency }}.
                        @if($appUrl !== '')
                            <br>Manage digest sections, thresholds, and recipients in
                            <a href="{{ $appUrl }}/settings/system/executive-digest" style="color:#1d4ed8;text-decoration:none;font-weight:600;">Executive Digest Settings</a>.
                        @endif
                    </td>
                </tr>

            </table>
        </td>
    </tr>
</table>
</body>
</html>

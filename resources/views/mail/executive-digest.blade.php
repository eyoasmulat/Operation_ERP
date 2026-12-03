@php
    $currency = (string) ($snapshot['currency'] ?? 'ETB');
    $appUrl = rtrim((string) ($snapshot['app_url'] ?? config('app.url')), '/');
    $headline = $snapshot['headline'] ?? [];
    $sections = $snapshot['sections'] ?? [];
    $charts = $charts ?? [];
    $overallStatus = (string) ($headline['status'] ?? 'healthy');

    $statusBadge = match ($overallStatus) {
        'critical' => ['label' => 'ACTION REQUIRED', 'bg' => '#dc2626', 'text' => '#ffffff'],
        'attention' => ['label' => 'NEEDS ATTENTION', 'bg' => '#d97706', 'text' => '#ffffff'],
        default => ['label' => 'ALL SYSTEMS HEALTHY', 'bg' => '#059669', 'text' => '#ffffff'],
    };

    $fmtMoney = static fn ($val): string => number_format((float) $val, 2).' '.$currency;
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
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Executive Awareness Digest</title>
</head>
<body style="margin:0;padding:0;background:#eef3f9;color:#0f172a;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;line-height:1.55;-webkit-font-smoothing:antialiased;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eef3f9;padding:36px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="720" cellspacing="0" cellpadding="0" style="max-width:720px;width:100%;">

                {{-- ==================== HERO MASTHEAD CARD ==================== --}}
                <tr>
                    <td>
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#0a2247;background-image:linear-gradient(135deg,#071a38 0%,#123d7a 100%);border-radius:16px;overflow:hidden;box-shadow:0 8px 24px rgba(10,34,71,0.12);">
                            <tr>
                                <td style="padding:32px 36px;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                        <tr>
                                            <td style="vertical-align:top;">
                                                <p style="margin:0 0 10px;font-size:11px;font-weight:700;letter-spacing:1.8px;text-transform:uppercase;color:#93c5fd;">
                                                    OPERATION ERP · EXECUTIVE BRIEFING
                                                </p>
                                                <h1 style="margin:0;font-size:28px;line-height:1.2;font-weight:800;color:#ffffff;">
                                                    {{ $isTest ? 'Test: Executive Awareness Digest' : 'Executive Awareness Digest' }}
                                                </h1>
                                                <p style="margin:10px 0 0;font-size:14px;color:#cbd5e1;">
                                                    <strong style="color:#ffffff;">{{ $snapshot['report_date'] ?? '' }}</strong>
                                                    &nbsp;·&nbsp; {{ $snapshot['timezone'] ?? '' }}
                                                </p>
                                            </td>
                                            <td align="right" style="vertical-align:top;padding-left:20px;">
                                                <span style="display:inline-block;background:{{ $statusBadge['bg'] }};color:{{ $statusBadge['text'] }};font-size:11px;font-weight:800;letter-spacing:0.9px;padding:7px 14px;border-radius:999px;white-space:nowrap;">
                                                    {{ $statusBadge['label'] }}
                                                </span>
                                                @if($appUrl !== '')
                                                    <div style="margin-top:14px;">
                                                        <a href="{{ $appUrl }}/dashboard" style="display:inline-block;background:rgba(255,255,255,0.15);color:#ffffff;text-decoration:none;font-size:13px;font-weight:700;padding:8px 16px;border-radius:8px;border:1px solid rgba(255,255,255,0.3);white-space:nowrap;">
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
                                    <td style="background:#fef3c7;padding:12px 36px;color:#92400e;font-size:12px;font-weight:700;">
                                        TEST MESSAGE — Generated on demand from your saved sections &amp; thresholds. No scheduled run was recorded.
                                    </td>
                                </tr>
                            @endif
                        </table>
                    </td>
                </tr>

                {{-- SPACER --}}
                <tr><td height="20" style="font-size:1px;line-height:1px;">&nbsp;</td></tr>

                {{-- ==================== 4-TILE EXECUTIVE KPI STRIP ==================== --}}
                @php
                    $netCash = $headline['net_cash_flow'] ?? null;
                    $netCashColor = $netCash === null ? '#475569' : ($netCash >= 0 ? '#047857' : '#be123c');
                    $revPct = $headline['revenue_achievement_percent'] ?? null;
                    $revColor = $revPct === null ? '#475569' : ($revPct >= 80 ? '#047857' : ($revPct >= 50 ? '#b45309' : '#be123c'));
                    $opsFlags = (int) ($headline['ops_red_flags'] ?? 0);
                    $opsColor = $opsFlags === 0 ? '#047857' : ($opsFlags >= 5 ? '#be123c' : '#b45309');
                    $approvalsTotal = (int) ($headline['pending_approvals'] ?? 0);
                    $approvalsColor = $approvalsTotal === 0 ? '#047857' : '#1d4ed8';
                @endphp
                <tr>
                    <td>
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                            <tr>
                                <td width="25%" style="padding-right:8px;vertical-align:top;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-top:4px solid {{ $netCashColor }};border-radius:12px;">
                                        <tr>
                                            <td style="padding:18px 16px;">
                                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#64748b;">Net Cash (30d)</div>
                                                <div style="margin-top:8px;font-size:20px;font-weight:800;color:{{ $netCashColor }};">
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
                                <td width="25%" style="padding:0 6px;vertical-align:top;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-top:4px solid {{ $revColor }};border-radius:12px;">
                                        <tr>
                                            <td style="padding:18px 16px;">
                                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#64748b;">Revenue Target</div>
                                                <div style="margin-top:8px;font-size:20px;font-weight:800;color:{{ $revColor }};">
                                                    {{ $revPct === null ? '—' : number_format($revPct, 1).'%' }}
                                                </div>
                                                <div style="margin-top:4px;font-size:11px;color:#64748b;">{{ $revPct === null ? 'No active batch' : 'Won vs. target' }}</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                                <td width="25%" style="padding:0 6px;vertical-align:top;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-top:4px solid {{ $opsColor }};border-radius:12px;">
                                        <tr>
                                            <td style="padding:18px 16px;">
                                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#64748b;">Ops Red Flags</div>
                                                <div style="margin-top:8px;font-size:20px;font-weight:800;color:{{ $opsColor }};">{{ $opsFlags }}</div>
                                                <div style="margin-top:4px;font-size:11px;color:#64748b;">{{ $opsFlags === 0 ? 'All clear' : 'Need attention' }}</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                                <td width="25%" style="padding-left:8px;vertical-align:top;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-top:4px solid {{ $approvalsColor }};border-radius:12px;">
                                        <tr>
                                            <td style="padding:18px 16px;">
                                                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;color:#64748b;">Approvals</div>
                                                <div style="margin-top:8px;font-size:20px;font-weight:800;color:{{ $approvalsColor }};">{{ $approvalsTotal }}</div>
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
                @forelse($sections as $key => $section)
                    <tr><td height="24" style="font-size:1px;line-height:1px;">&nbsp;</td></tr>

                    {{-- ===================== 1. FINANCE PULSE CARD ===================== --}}
                    @if($key === 'finance')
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
                                        <td style="padding:28px 32px;">
                                            {{-- Card Header --}}
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e2e8f0;padding-bottom:14px;">
                                                <tr>
                                                    <td>
                                                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#2563eb;">Section 01</div>
                                                        <h2 style="margin:4px 0 0;font-size:20px;font-weight:800;color:#0a2247;">
                                                            {{ config("executive_digest.sections.{$key}", 'Finance Pulse') }}
                                                        </h2>
                                                    </td>
                                                    <td align="right" style="vertical-align:bottom;font-size:12px;color:#64748b;">
                                                        {{ $section['period_start'] ?? '' }} &rarr; {{ $snapshot['report_date'] ?? '' }}
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- Vertical Column Chart (Cash In / Out / Overdue AR / AP) --}}
                                            @if($financeChart !== null)
                                                <div style="margin-top:22px;text-align:center;border:1px solid #edf2f7;border-radius:12px;padding:14px 8px;background:#ffffff;">
                                                    <img src="{{ $financeChart }}" alt="Finance Cash Flow and Overdue Comparison Chart" width="640" style="display:block;max-width:100%;height:auto;margin:0 auto;" />
                                                </div>
                                            @endif

                                            {{-- Summary Highlight Row --}}
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:20px;">
                                                <tr>
                                                    <td width="33.3%" style="padding-right:8px;">
                                                        <div style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:14px 16px;">
                                                            <div style="font-size:11px;font-weight:700;color:#065f46;text-transform:uppercase;">CASH IN (30D)</div>
                                                            <div style="margin-top:6px;font-size:16px;font-weight:800;color:#064e3b;">{{ $fmtMoney($cashIn) }}</div>
                                                        </div>
                                                    </td>
                                                    <td width="33.3%" style="padding:0 4px;">
                                                        <div style="background:#fff1f2;border:1px solid #fecdd3;border-radius:10px;padding:14px 16px;">
                                                            <div style="font-size:11px;font-weight:700;color:#9f1239;text-transform:uppercase;">CASH OUT (30D)</div>
                                                            <div style="margin-top:6px;font-size:16px;font-weight:800;color:#881337;">{{ $fmtMoney($cashOut) }}</div>
                                                        </div>
                                                    </td>
                                                    <td width="33.3%" style="padding-left:8px;">
                                                        <div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;padding:14px 16px;">
                                                            <div style="font-size:11px;font-weight:700;color:#475569;text-transform:uppercase;">NET CASH FLOW</div>
                                                            <div style="margin-top:6px;font-size:16px;font-weight:800;color:{{ $netCashVal >= 0 ? '#047857' : '#be123c' }};">
                                                                {{ $netCashVal >= 0 ? '+' : '' }}{{ $fmtMoney($netCashVal) }}
                                                            </div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- Cost Centers >= Threshold Budget Bars --}}
                                            <h3 style="margin:26px 0 12px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#334155;">
                                                Cost Centers at or Above {{ $section['budget_threshold_percent'] ?? 80 }}% Budget
                                            </h3>
                                            @if(empty($section['cost_centers_near_budget']))
                                                <p style="margin:0;padding:14px 16px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;color:#065f46;font-size:13px;font-weight:600;">
                                                    All cost centers are operating safely below {{ $section['budget_threshold_percent'] ?? 80 }}%.
                                                </p>
                                            @else
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
                                                    <tr>
                                                        <td style="padding:14px 20px;">
                                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                                                @foreach($section['cost_centers_near_budget'] as $center)
                                                                    @php
                                                                        $pct = (float) ($center['utilization_percent'] ?? 0);
                                                                        $barWidth = min(100, max(5, (int) round($pct)));
                                                                        $barColor = $pct >= 100 ? '#dc2626' : '#f59e0b';
                                                                    @endphp
                                                                    <tr>
                                                                        <td style="padding:10px 0;">
                                                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                                                                <tr>
                                                                                    <td style="font-size:13px;font-weight:700;color:#0f172a;">
                                                                                        {{ $center['name'] }}
                                                                                        @if(!empty($center['manager_name']))
                                                                                            <span style="font-weight:400;color:#64748b;"> · {{ $center['manager_name'] }}</span>
                                                                                        @endif
                                                                                    </td>
                                                                                    <td align="right" style="font-size:13px;font-weight:800;color:{{ $barColor }};">
                                                                                        {{ number_format($pct, 1) }}%
                                                                                    </td>
                                                                                </tr>
                                                                            </table>
                                                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:7px;background:#e2e8f0;border-radius:999px;overflow:hidden;">
                                                                                <tr>
                                                                                    <td width="{{ $barWidth }}%" height="10" style="background:{{ $barColor }};font-size:1px;line-height:1px;">&nbsp;</td>
                                                                                    @if($barWidth < 100)
                                                                                        <td width="{{ 100 - $barWidth }}%" height="10" style="background:#e2e8f0;font-size:1px;line-height:1px;">&nbsp;</td>
                                                                                    @endif
                                                                                </tr>
                                                                            </table>
                                                                            @if(isset($center['actual_expense'], $center['annual_budget']))
                                                                                <div style="margin-top:5px;font-size:12px;color:#64748b;">
                                                                                    Spent <strong style="color:#334155;">{{ $fmtMoney($center['actual_expense']) }}</strong> of {{ $fmtMoney($center['annual_budget']) }} budget
                                                                                </div>
                                                                            @endif
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            </table>
                                                        </td>
                                                    </tr>
                                                </table>
                                            @endif

                                            {{-- Top Overdue Receivables Table --}}
                                            @if(!empty($section['top_overdue_invoices']))
                                                <h3 style="margin:26px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#9a3412;">
                                                    Overdue Customer Invoices ({{ (int) ($section['overdue_ar_count'] ?? 0) }} · {{ $fmtMoney($section['overdue_ar'] ?? 0) }})
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;font-size:13px;">
                                                    <tr style="background:#f8fafc;color:#475569;">
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Invoice</th>
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Customer</th>
                                                        <th align="right" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Age</th>
                                                        <th align="right" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Balance Due</th>
                                                    </tr>
                                                    @foreach($section['top_overdue_invoices'] as $i => $inv)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="padding:11px 14px;font-weight:700;">
                                                                <a href="{{ $inv['url'] }}" style="color:#1d4ed8;text-decoration:none;">{{ $inv['invoice_number'] }}</a>
                                                            </td>
                                                            <td style="padding:11px 14px;color:#334155;">{{ $inv['customer_name'] }}</td>
                                                            <td align="right" style="padding:11px 14px;color:#b45309;font-weight:700;">{{ $inv['days_overdue'] }}d</td>
                                                            <td align="right" style="padding:11px 14px;font-weight:800;color:#0f172a;">{{ $fmtMoney($inv['balance_due']) }}</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- Top Overdue Vendor Bills Table --}}
                                            @if(!empty($section['top_overdue_bills']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#991b1b;">
                                                    Overdue Vendor Bills ({{ (int) ($section['overdue_ap_count'] ?? 0) }} · {{ $fmtMoney($section['overdue_ap'] ?? 0) }})
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;font-size:13px;">
                                                    <tr style="background:#f8fafc;color:#475569;">
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Bill</th>
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Vendor</th>
                                                        <th align="right" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Age</th>
                                                        <th align="right" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Balance Due</th>
                                                    </tr>
                                                    @foreach($section['top_overdue_bills'] as $i => $bill)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="padding:11px 14px;font-weight:700;">
                                                                <a href="{{ $bill['url'] }}" style="color:#1d4ed8;text-decoration:none;">{{ $bill['bill_number'] }}</a>
                                                            </td>
                                                            <td style="padding:11px 14px;color:#334155;">{{ $bill['vendor_name'] }}</td>
                                                            <td align="right" style="padding:11px 14px;color:#be123c;font-weight:700;">{{ $bill['days_overdue'] }}d</td>
                                                            <td align="right" style="padding:11px 14px;font-weight:800;color:#0f172a;">{{ $fmtMoney($bill['balance_due']) }}</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                    {{-- ===================== 2. REVENUE & PIPELINE CARD ===================== --}}
                    @elseif($key === 'revenue')
                        @php $revDonut = $chartSrc('revenue_donut', 'revenue-donut.png'); @endphp
                        <tr>
                            <td>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-radius:16px;overflow:hidden;">
                                    <tr>
                                        <td style="padding:28px 32px;">
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e2e8f0;padding-bottom:14px;">
                                                <tr>
                                                    <td>
                                                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#2563eb;">Section 02</div>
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
                                                <p style="margin:20px 0 0;padding:16px 18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;color:#475569;font-size:13px;">
                                                    No posted revenue target batch covers {{ $snapshot['report_date'] ?? 'today' }}.
                                                </p>
                                            @else
                                                {{-- Donut Gauge + Team Progress Bars Side-by-Side --}}
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:22px;">
                                                    <tr>
                                                        @if($revDonut !== null)
                                                            <td width="220" align="center" style="vertical-align:middle;padding-right:20px;">
                                                                <img src="{{ $revDonut }}" alt="Revenue Target Attainment Donut Chart" width="200" style="display:block;width:200px;height:200px;margin:0 auto;" />
                                                                <div style="margin-top:6px;font-size:12px;color:#475569;">
                                                                    <strong style="color:#0f172a;">{{ (int) ($section['won_count'] ?? 0) }} wins</strong> · {{ $fmtMoney($section['won_revenue'] ?? 0) }}
                                                                </div>
                                                                <div style="font-size:11px;color:#64748b;">
                                                                    Target: {{ $fmtMoney($section['target_amount'] ?? 0) }}
                                                                </div>
                                                            </td>
                                                        @endif
                                                        <td style="vertical-align:middle;">
                                                            <div style="font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#475569;margin-bottom:12px;">
                                                                Team Attainment Breakdown
                                                            </div>
                                                            @foreach(($section['teams'] ?? []) as $team)
                                                                @php
                                                                    $tPct = (float) ($team['achievement_percent'] ?? 0);
                                                                    $tBar = min(100, max(4, (int) round($tPct)));
                                                                    $tColor = $tPct >= 80 ? '#10b981' : ($tPct >= 50 ? '#2563eb' : '#f59e0b');
                                                                @endphp
                                                                <div style="margin-bottom:16px;padding:12px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
                                                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                                                        <tr>
                                                                            <td style="font-size:13px;font-weight:700;color:#0f172a;">
                                                                                {{ $team['name'] }}
                                                                                <span style="display:inline-block;margin-left:6px;background:#e0e7ff;color:#3730a3;font-size:10px;font-weight:700;padding:2px 7px;border-radius:999px;">{{ ucfirst($team['deal_type']) }}</span>
                                                                            </td>
                                                                            <td align="right" style="font-size:13px;font-weight:800;color:{{ $tColor }};">
                                                                                {{ number_format($tPct, 1) }}%
                                                                            </td>
                                                                        </tr>
                                                                    </table>
                                                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:8px;background:#e2e8f0;border-radius:999px;overflow:hidden;">
                                                                        <tr>
                                                                            <td width="{{ $tBar }}%" height="9" style="background:{{ $tColor }};font-size:1px;line-height:1px;">&nbsp;</td>
                                                                            @if($tBar < 100)
                                                                                <td width="{{ 100 - $tBar }}%" height="9" style="background:#e2e8f0;font-size:1px;line-height:1px;">&nbsp;</td>
                                                                            @endif
                                                                        </tr>
                                                                    </table>
                                                                    <div style="margin-top:6px;font-size:12px;color:#64748b;">
                                                                        {{ $fmtMoney($team['won_revenue']) }} won of {{ $fmtMoney($team['target_amount']) }} ({{ (int) ($team['won_count'] ?? 0) }} wins)
                                                                    </div>
                                                                </div>
                                                            @endforeach
                                                        </td>
                                                    </tr>
                                                </table>
                                            @endif

                                            {{-- CRM Pipeline Strip --}}
                                            @if(!empty($section['pipeline']))
                                                @php $pipe = $section['pipeline']; @endphp
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:22px;border-top:1px solid #e2e8f0;padding-top:20px;">
                                                    <tr>
                                                        <td width="33.3%" style="padding-right:8px;vertical-align:top;">
                                                            <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px 16px;">
                                                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#1e40af;">Open Pipeline</div>
                                                                <div style="margin-top:6px;font-size:16px;font-weight:800;color:#1e3a8a;">{{ $fmtMoney($pipe['open_pipeline_value'] ?? 0) }}</div>
                                                                <div style="margin-top:3px;font-size:12px;color:#1d4ed8;">{{ (int) ($pipe['open_deals_count'] ?? 0) }} active deals</div>
                                                            </div>
                                                        </td>
                                                        <td width="33.3%" style="padding:0 4px;vertical-align:top;">
                                                            <div style="background:#f5f3ff;border:1px solid #ddd6fe;border-radius:10px;padding:14px 16px;">
                                                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#5b21b6;">Closing This Month</div>
                                                                <div style="margin-top:6px;font-size:16px;font-weight:800;color:#4c1d95;">{{ $fmtMoney($pipe['closing_this_month_value'] ?? 0) }}</div>
                                                                <div style="margin-top:3px;font-size:12px;color:#6d28d9;">{{ (int) ($pipe['closing_this_month_count'] ?? 0) }} deals due</div>
                                                            </div>
                                                        </td>
                                                        <td width="33.3%" style="padding-left:8px;vertical-align:top;">
                                                            <div style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:14px 16px;">
                                                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#065f46;">New Leads (7d)</div>
                                                                <div style="margin-top:6px;font-size:16px;font-weight:800;color:#064e3b;">{{ (int) ($pipe['new_leads_7d'] ?? 0) }}</div>
                                                                <div style="margin-top:3px;font-size:12px;color:#047857;">Fresh CRM intake</div>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                </table>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                    {{-- ===================== 3. OPERATIONS RED FLAGS CARD ===================== --}}
                    @elseif($key === 'operations')
                        @php $opsChart = $chartSrc('operations_bars', 'operations-bars.png'); @endphp
                        <tr>
                            <td>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ffffff;border:1px solid #d7e2f0;border-radius:16px;overflow:hidden;">
                                    <tr>
                                        <td style="padding:28px 32px;">
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e2e8f0;padding-bottom:14px;">
                                                <tr>
                                                    <td>
                                                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#2563eb;">Section 03</div>
                                                        <h2 style="margin:4px 0 0;font-size:20px;font-weight:800;color:#0a2247;">
                                                            {{ config("executive_digest.sections.{$key}", 'Operations Red Flags') }}
                                                        </h2>
                                                    </td>
                                                    <td align="right" style="vertical-align:bottom;font-size:12px;">
                                                        @if($appUrl !== '')
                                                            <a href="{{ $appUrl }}/operations/command" style="color:#1d4ed8;text-decoration:none;font-weight:700;">Open Command Radar &rarr;</a>
                                                        @endif
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- Horizontal Severity Bar Chart --}}
                                            @if($opsChart !== null)
                                                <div style="margin-top:22px;text-align:center;border:1px solid #edf2f7;border-radius:12px;padding:14px 8px;background:#ffffff;">
                                                    <img src="{{ $opsChart }}" alt="Operations Exceptions Horizontal Bar Chart" width="640" style="display:block;max-width:100%;height:auto;margin:0 auto;" />
                                                </div>
                                            @endif

                                            {{-- Flagged Projects --}}
                                            @if(!empty($section['flagged_projects']))
                                                <h3 style="margin:26px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#334155;">
                                                    At-Risk &amp; Overdue Projects
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;font-size:13px;">
                                                    <tr style="background:#f8fafc;color:#475569;">
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Project</th>
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Team &amp; Lead</th>
                                                        <th align="right" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Status Flag</th>
                                                    </tr>
                                                    @foreach($section['flagged_projects'] as $i => $proj)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="padding:12px 14px;">
                                                                <a href="{{ $proj['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $proj['name'] }}</a>
                                                                <div style="margin-top:2px;font-size:11px;color:#64748b;">{{ $proj['project_number'] }}</div>
                                                            </td>
                                                            <td style="padding:12px 14px;color:#334155;">
                                                                {{ $proj['unit'] }}
                                                                <div style="margin-top:2px;font-size:11px;color:#64748b;">Lead: {{ $proj['lead'] }}</div>
                                                            </td>
                                                            <td align="right" style="padding:12px 14px;white-space:nowrap;">
                                                                @if($proj['status'] === 'at_risk')
                                                                    <span style="display:inline-block;background:#fee2e2;color:#991b1b;font-size:10px;font-weight:800;padding:3px 8px;border-radius:999px;">AT RISK</span>
                                                                @endif
                                                                @if((int) ($proj['days_overdue'] ?? 0) > 0)
                                                                    <span style="display:inline-block;background:#fef3c7;color:#92400e;font-size:10px;font-weight:800;padding:3px 8px;border-radius:999px;">{{ $proj['days_overdue'] }}d OVERDUE</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- Overdue High/Critical Tasks --}}
                                            @if(!empty($section['top_overdue_tasks']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#334155;">
                                                    Overdue High &amp; Critical Tasks
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;font-size:13px;">
                                                    <tr style="background:#f8fafc;color:#475569;">
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Task</th>
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Assignee</th>
                                                        <th align="right" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Priority / Age</th>
                                                    </tr>
                                                    @foreach($section['top_overdue_tasks'] as $i => $task)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="padding:12px 14px;">
                                                                <a href="{{ $task['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $task['title'] }}</a>
                                                                <div style="margin-top:2px;font-size:11px;color:#64748b;">{{ $task['task_number'] }} · {{ $task['project_name'] }}</div>
                                                            </td>
                                                            <td style="padding:12px 14px;color:#334155;">{{ $task['assignee'] }}</td>
                                                            <td align="right" style="padding:12px 14px;white-space:nowrap;">
                                                                <span style="display:inline-block;background:{{ $task['priority'] === 'critical' ? '#fee2e2' : '#ffedd5' }};color:{{ $task['priority'] === 'critical' ? '#991b1b' : '#9a3412' }};font-size:10px;font-weight:800;padding:3px 8px;border-radius:999px;text-transform:uppercase;">{{ $task['priority'] }}</span>
                                                                <strong style="margin-left:6px;color:#be123c;">{{ $task['days_overdue'] }}d</strong>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            @endif

                                            {{-- Pending Ops Escalations --}}
                                            @if(!empty($section['top_pending_escalations']))
                                                <h3 style="margin:24px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#334155;">
                                                    Operations Monitoring Items Awaiting Review (&gt; {{ $section['escalation_threshold_hours'] ?? 24 }}h)
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;font-size:13px;">
                                                    <tr style="background:#f8fafc;color:#475569;">
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Monitored Item</th>
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Team</th>
                                                        <th align="right" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Waiting</th>
                                                    </tr>
                                                    @foreach($section['top_pending_escalations'] as $i => $esc)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="padding:12px 14px;">
                                                                <a href="{{ $esc['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $esc['title'] }}</a>
                                                                <div style="margin-top:2px;font-size:11px;color:#64748b;">{{ $esc['escalation_number'] }}</div>
                                                            </td>
                                                            <td style="padding:12px 14px;color:#334155;">{{ $esc['unit'] }}</td>
                                                            <td align="right" style="padding:12px 14px;font-weight:800;color:#7c3aed;">{{ $esc['hours_pending'] }}h</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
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
                                        <td style="padding:28px 32px;">
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e2e8f0;padding-bottom:14px;">
                                                <tr>
                                                    <td>
                                                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#2563eb;">Section 04</div>
                                                        <h2 style="margin:4px 0 0;font-size:20px;font-weight:800;color:#0a2247;">
                                                            {{ config("executive_digest.sections.{$key}", 'Pending Approvals') }}
                                                        </h2>
                                                    </td>
                                                    <td align="right" style="vertical-align:bottom;font-size:13px;font-weight:800;color:#1d4ed8;">
                                                        {{ (int) ($section['total'] ?? 0) }} total pending
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- Multi-Slice Donut Chart + Interactive Legend Side-by-Side --}}
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:22px;">
                                                <tr>
                                                    @if($approvalsDonut !== null)
                                                        <td width="220" align="center" style="vertical-align:middle;padding-right:20px;">
                                                            <img src="{{ $approvalsDonut }}" alt="Pending Approvals Breakdown Donut Chart" width="200" style="display:block;width:200px;height:200px;margin:0 auto;" />
                                                        </td>
                                                    @endif
                                                    <td style="vertical-align:middle;">
                                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
                                                            @foreach($approvalLegend as $idx => [$field, $label, $path, $color])
                                                                @php $cnt = (int) ($section[$field] ?? 0); @endphp
                                                                <tr style="{{ $idx > 0 ? 'border-top:1px solid #e2e8f0;' : '' }}">
                                                                    <td style="padding:10px 14px;font-size:13px;color:#0f172a;font-weight:600;">
                                                                        <span style="display:inline-block;width:10px;height:10px;border-radius:3px;background:{{ $color }};margin-right:8px;vertical-align:middle;"></span>
                                                                        {{ $label }}
                                                                    </td>
                                                                    <td align="right" style="padding:10px 14px;font-size:13px;white-space:nowrap;">
                                                                        <strong style="color:{{ $cnt > 0 ? $color : '#94a3b8' }};">{{ $cnt }}</strong>
                                                                        @if($cnt > 0 && $appUrl !== '')
                                                                            &nbsp;&nbsp;<a href="{{ $appUrl.$path }}" style="color:#1d4ed8;text-decoration:none;font-size:12px;font-weight:700;">Review &rarr;</a>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </table>
                                                    </td>
                                                </tr>
                                            </table>

                                            {{-- Detailed Pending Approval Items Table --}}
                                            @if(!empty($section['items']))
                                                <h3 style="margin:26px 0 10px;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:#334155;">
                                                    Items Awaiting Approval
                                                </h3>
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;font-size:13px;">
                                                    <tr style="background:#f8fafc;color:#475569;">
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Type</th>
                                                        <th align="left" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Item &amp; Requester</th>
                                                        <th align="right" style="padding:11px 14px;font-weight:700;font-size:11px;text-transform:uppercase;">Value / Detail</th>
                                                    </tr>
                                                    @foreach($section['items'] as $i => $item)
                                                        <tr style="border-top:1px solid #e2e8f0;background:{{ $i % 2 === 1 ? '#f8fafc' : '#ffffff' }};">
                                                            <td style="padding:12px 14px;vertical-align:top;white-space:nowrap;">
                                                                <span style="display:inline-block;background:{{ $item['badge_bg'] ?? '#e2e8f0' }};color:{{ $item['badge_text'] ?? '#334155' }};font-size:10px;font-weight:800;padding:3px 8px;border-radius:999px;text-transform:uppercase;">
                                                                    {{ $item['category_label'] ?? 'Approval' }}
                                                                </span>
                                                            </td>
                                                            <td style="padding:12px 14px;vertical-align:top;">
                                                                <a href="{{ $item['url'] }}" style="color:#1d4ed8;text-decoration:none;font-weight:700;">{{ $item['title'] }}</a>
                                                                <div style="margin-top:3px;font-size:11px;color:#64748b;">
                                                                    {{ $item['reference'] }} · {{ $item['requester'] }}
                                                                    @if((int) ($item['days_waiting'] ?? 0) > 0)
                                                                        · Waiting {{ $item['days_waiting'] }}d
                                                                    @endif
                                                                </div>
                                                            </td>
                                                            <td align="right" style="padding:12px 14px;vertical-align:top;font-weight:700;color:#0f172a;white-space:nowrap;">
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
                        <td style="background:#ffffff;border:1px solid #d7e2f0;border-radius:16px;padding:28px 32px;color:#64748b;font-size:14px;">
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

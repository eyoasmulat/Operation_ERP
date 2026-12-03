<?php

namespace App\Services\ExecutiveDigest;

use GdImage;

/**
 * Generates crisp, email-client-safe PNG charts (embedded via CID in SMTP mail
 * or data URI in standalone HTML previews) using PHP's built-in GD + FreeType.
 * Zero external APIs or JS/SVG dependencies.
 */
final class ExecutiveDigestChartRenderer
{
    private ?string $regularFont = null;

    private ?string $boldFont = null;

    public function __construct()
    {
        $this->regularFont = $this->findFont([
            '/usr/share/fonts/truetype/noto/NotoSans-Regular.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        ]);
        $this->boldFont = $this->findFont([
            '/usr/share/fonts/truetype/noto/NotoSans-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        ]) ?? $this->regularFont;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, string> chart key => raw PNG bytes
     */
    public function renderAll(array $snapshot): array
    {
        if (! extension_loaded('gd')) {
            return [];
        }

        $sections = $snapshot['sections'] ?? [];
        $currency = (string) ($snapshot['currency'] ?? 'ETB');
        $charts = [];

        if (isset($sections['finance'])) {
            $png = $this->renderFinanceColumnChart($sections['finance'], $currency);
            if ($png !== null) {
                $charts['finance_columns'] = $png;
            }
        }

        if (isset($sections['revenue']) && ! empty($sections['revenue']['target_batch'])) {
            $png = $this->renderRevenueDonutGauge($sections['revenue']);
            if ($png !== null) {
                $charts['revenue_donut'] = $png;
            }
        }

        if (isset($sections['operations'])) {
            $png = $this->renderOperationsHorizontalBars($sections['operations']);
            if ($png !== null) {
                $charts['operations_bars'] = $png;
            }
        }

        if (isset($sections['approvals'])) {
            $png = $this->renderApprovalsDonutChart($sections['approvals']);
            if ($png !== null) {
                $charts['approvals_donut'] = $png;
            }
        }

        return $charts;
    }

    /**
     * Chart 1: Vertical Column Chart comparing Cash In, Cash Out, Overdue AR, and Overdue AP.
     *
     * @param  array<string, mixed>  $finance
     */
    private function renderFinanceColumnChart(array $finance, string $currency): ?string
    {
        $w = 640;
        $h = 240;
        $im = $this->createCanvas($w, $h);
        if ($im === null) {
            return null;
        }

        $bars = [
            ['label' => 'Cash In (30d)', 'value' => (float) ($finance['cash_in'] ?? 0), 'color' => [16, 185, 129]],
            ['label' => 'Cash Out (30d)', 'value' => (float) ($finance['cash_out'] ?? 0), 'color' => [244, 63, 94]],
            ['label' => 'Overdue AR', 'value' => (float) ($finance['overdue_ar'] ?? 0), 'color' => [245, 158, 11]],
            ['label' => 'Overdue AP', 'value' => (float) ($finance['overdue_ap'] ?? 0), 'color' => [220, 38, 38]],
        ];

        $maxVal = max(1.0, ...array_map(static fn (array $b): float => $b['value'], $bars));

        $gridColor = $this->color($im, 226, 232, 240);
        $axisColor = $this->color($im, 148, 163, 184);
        $labelColor = $this->color($im, 71, 85, 105);
        $valueColor = $this->color($im, 15, 23, 42);
        $titleColor = $this->color($im, 100, 116, 139);

        $topPad = 42;
        $bottomY = 196;
        $chartHeight = $bottomY - $topPad;
        $leftX = 36;
        $rightX = $w - 28;

        // Horizontal gridlines (4 levels)
        for ($i = 0; $i <= 3; $i++) {
            $y = (int) round($bottomY - ($chartHeight * ($i / 3)));
            imageline($im, $leftX, $y, $rightX, $y, $i === 0 ? $axisColor : $gridColor);
        }

        $this->drawText($im, 9.5, $leftX, 20, $titleColor, "FINANCE CASH & OVERDUE COMPARISON ({$currency})", true);

        $slotWidth = (int) floor(($rightX - $leftX) / count($bars));
        $barWidth = 74;

        foreach ($bars as $idx => $bar) {
            $centerX = $leftX + ($idx * $slotWidth) + (int) ($slotWidth / 2);
            $x1 = $centerX - (int) ($barWidth / 2);
            $x2 = $centerX + (int) ($barWidth / 2);

            $ratio = $bar['value'] > 0 ? ($bar['value'] / $maxVal) : 0.0;
            $barH = $bar['value'] > 0 ? max(8, (int) round($ratio * ($chartHeight - 14))) : 4;
            $y1 = $bottomY - $barH;

            $col = $bar['value'] > 0
                ? $this->color($im, $bar['color'][0], $bar['color'][1], $bar['color'][2])
                : $this->color($im, 203, 213, 225);

            imagefilledrectangle($im, $x1, $y1, $x2, $bottomY - 1, $col);

            // Value above bar
            $valText = $this->compactMoney($bar['value']);
            $this->drawCenteredText($im, 10.5, $centerX, $y1 - 8, $valueColor, $valText, true);

            // Label below axis
            $this->drawCenteredText($im, 9.5, $centerX, $bottomY + 22, $labelColor, $bar['label'], false);
        }

        return $this->toPng($im);
    }

    /**
     * Chart 2: Radial Donut Gauge for Revenue Target Attainment %.
     *
     * @param  array<string, mixed>  $revenue
     */
    private function renderRevenueDonutGauge(array $revenue): ?string
    {
        $size = 210;
        $im = $this->createCanvas($size, $size);
        if ($im === null) {
            return null;
        }

        $pct = max(0.0, (float) ($revenue['achievement_percent'] ?? 0.0));
        $clamped = min(100.0, $pct);
        $cx = (int) ($size / 2);
        $cy = (int) ($size / 2);
        $outerD = 172;
        $innerD = 114;

        $trackCol = $this->color($im, 226, 232, 240);
        $fillRgb = $pct >= 80 ? [16, 185, 129] : ($pct >= 50 ? [37, 99, 235] : [245, 158, 11]);
        $fillCol = $this->color($im, $fillRgb[0], $fillRgb[1], $fillRgb[2]);
        $white = $this->color($im, 255, 255, 255);
        $ink = $this->color($im, 15, 23, 42);
        $muted = $this->color($im, 100, 116, 139);

        // Background track ring
        imagefilledellipse($im, $cx, $cy, $outerD, $outerD, $trackCol);

        // Progress arc starting from 12 o'clock (-90 deg)
        if ($clamped > 0.5) {
            $endAngle = (int) round(-90 + ($clamped / 100.0) * 360);
            imagefilledarc($im, $cx, $cy, $outerD, $outerD, -90, $endAngle, $fillCol, IMG_ARC_PIE);
        }

        // Inner white cutout
        imagefilledellipse($im, $cx, $cy, $innerD, $innerD, $white);

        // Center metric text
        $this->drawCenteredText($im, 20.0, $cx, $cy + 4, $ink, number_format($pct, 1).'%', true);
        $this->drawCenteredText($im, 8.5, $cx, $cy + 24, $muted, 'OF TARGET', true);

        return $this->toPng($im);
    }

    /**
     * Chart 3: Horizontal Severity Bar Chart for Operations Exceptions.
     *
     * @param  array<string, mixed>  $ops
     */
    private function renderOperationsHorizontalBars(array $ops): ?string
    {
        $rows = [
            ['label' => 'At-Risk Projects', 'value' => (int) ($ops['at_risk_projects'] ?? 0), 'color' => [220, 38, 38]],
            ['label' => 'Overdue Projects', 'value' => (int) ($ops['overdue_projects'] ?? 0), 'color' => [217, 119, 6]],
            ['label' => 'Overdue High/Crit Tasks', 'value' => (int) ($ops['overdue_high_priority_tasks'] ?? 0), 'color' => [225, 29, 72]],
            ['label' => 'Overdue Tickets', 'value' => (int) ($ops['overdue_open_tickets'] ?? 0), 'color' => [245, 158, 11]],
            ['label' => 'Ticket SLA Breaches', 'value' => (int) ($ops['sla_breached_open_tickets'] ?? 0), 'color' => [185, 28, 28]],
            ['label' => 'Pending Escalations', 'value' => (int) ($ops['pending_escalations'] ?? 0), 'color' => [124, 58, 237]],
        ];

        $w = 640;
        $h = 228;
        $im = $this->createCanvas($w, $h);
        if ($im === null) {
            return null;
        }

        $maxVal = max(1, ...array_map(static fn (array $r): int => $r['value'], $rows));
        $labelX = 16;
        $barStartX = 196;
        $barMaxW = 380;
        $rowH = 30;
        $startY = 38;

        $titleCol = $this->color($im, 100, 116, 139);
        $labelCol = $this->color($im, 51, 65, 85);
        $trackCol = $this->color($im, 241, 245, 249);
        $zeroCol = $this->color($im, 203, 213, 225);
        $inkCol = $this->color($im, 15, 23, 42);

        $this->drawText($im, 9.5, $labelX, 20, $titleCol, 'OPERATIONS EXCEPTION BREAKDOWN', true);

        foreach ($rows as $idx => $row) {
            $y = $startY + ($idx * $rowH);
            $this->drawText($im, 9.5, $labelX, $y + 13, $labelCol, $row['label'], false);

            // Track
            imagefilledrectangle($im, $barStartX, $y + 2, $barStartX + $barMaxW, $y + 18, $trackCol);

            // Bar
            if ($row['value'] > 0) {
                $bw = max(14, (int) round(($row['value'] / $maxVal) * $barMaxW));
                $barCol = $this->color($im, $row['color'][0], $row['color'][1], $row['color'][2]);
                imagefilledrectangle($im, $barStartX, $y + 2, $barStartX + $bw, $y + 18, $barCol);
                $this->drawText($im, 10.0, $barStartX + $barMaxW + 12, $y + 14, $barCol, (string) $row['value'], true);
            } else {
                imagefilledrectangle($im, $barStartX, $y + 2, $barStartX + 4, $y + 18, $zeroCol);
                $this->drawText($im, 10.0, $barStartX + $barMaxW + 12, $y + 14, $inkCol, '0', false);
            }
        }

        return $this->toPng($im);
    }

    /**
     * Chart 4: Multi-Slice Donut Breakdown for Pending Approvals.
     *
     * @param  array<string, mixed>  $approvals
     */
    private function renderApprovalsDonutChart(array $approvals): ?string
    {
        $slices = [
            ['label' => 'Expenses', 'value' => (int) ($approvals['expense_claims'] ?? 0), 'color' => [37, 99, 235]],
            ['label' => 'Procurement', 'value' => (int) ($approvals['procurement_requisitions'] ?? 0), 'color' => [124, 58, 237]],
            ['label' => 'Leave', 'value' => (int) ($approvals['leave_requests'] ?? 0), 'color' => [8, 145, 178]],
            ['label' => 'Weekly Plans', 'value' => (int) ($approvals['weekly_plans'] ?? 0), 'color' => [5, 150, 105]],
            ['label' => 'Documents', 'value' => (int) ($approvals['business_documents'] ?? 0), 'color' => [217, 119, 6]],
            ['label' => 'Scope Changes', 'value' => (int) ($approvals['project_scope_changes'] ?? 0), 'color' => [220, 38, 38]],
        ];

        $size = 210;
        $im = $this->createCanvas($size, $size);
        if ($im === null) {
            return null;
        }

        $total = array_sum(array_map(static fn (array $s): int => $s['value'], $slices));
        $cx = (int) ($size / 2);
        $cy = (int) ($size / 2);
        $outerD = 172;
        $innerD = 108;

        $white = $this->color($im, 255, 255, 255);
        $track = $this->color($im, 226, 232, 240);
        $ink = $this->color($im, 15, 23, 42);
        $muted = $this->color($im, 100, 116, 139);

        if ($total === 0) {
            imagefilledellipse($im, $cx, $cy, $outerD, $outerD, $track);
        } else {
            $start = -90.0;
            foreach ($slices as $slice) {
                if ($slice['value'] <= 0) {
                    continue;
                }
                $sweep = ($slice['value'] / $total) * 360.0;
                $end = $start + $sweep;
                $col = $this->color($im, $slice['color'][0], $slice['color'][1], $slice['color'][2]);
                imagefilledarc(
                    $im,
                    $cx,
                    $cy,
                    $outerD,
                    $outerD,
                    (int) round($start),
                    max((int) round($start) + 1, (int) round($end)),
                    $col,
                    IMG_ARC_PIE,
                );
                $start = $end;
            }
        }

        imagefilledellipse($im, $cx, $cy, $innerD, $innerD, $white);
        $this->drawCenteredText($im, 24.0, $cx, $cy + 6, $ink, (string) $total, true);
        $this->drawCenteredText($im, 8.5, $cx, $cy + 25, $muted, 'PENDING', true);

        return $this->toPng($im);
    }

    private function createCanvas(int $width, int $height): ?GdImage
    {
        $im = imagecreatetruecolor($width, $height);
        if ($im === false) {
            return null;
        }
        imageantialias($im, true);
        $white = imagecolorallocate($im, 255, 255, 255);
        imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, $white);

        return $im;
    }

    private function color(GdImage $im, int $r, int $g, int $b): int
    {
        return (int) imagecolorallocate($im, $r, $g, $b);
    }

    private function drawText(GdImage $im, float $size, int $x, int $y, int $color, string $text, bool $bold): void
    {
        $font = $bold ? $this->boldFont : $this->regularFont;
        if ($font !== null && function_exists('imagettftext')) {
            imagettftext($im, $size, 0, $x, $y, $color, $font, $text);

            return;
        }
        imagestring($im, $bold ? 4 : 3, $x, max(0, $y - 12), $text, $color);
    }

    private function drawCenteredText(GdImage $im, float $size, int $cx, int $y, int $color, string $text, bool $bold): void
    {
        $font = $bold ? $this->boldFont : $this->regularFont;
        if ($font !== null && function_exists('imagettfbbox')) {
            $box = imagettfbbox($size, 0, $font, $text);
            if ($box !== false) {
                $textW = abs($box[4] - $box[0]);
                imagettftext($im, $size, 0, (int) round($cx - ($textW / 2)), $y, $color, $font, $text);

                return;
            }
        }
        $fontId = $bold ? 4 : 3;
        $textW = imagefontwidth($fontId) * strlen($text);
        imagestring($im, $fontId, (int) round($cx - ($textW / 2)), max(0, $y - 12), $text, $color);
    }

    private function compactMoney(float $value): string
    {
        if ($value >= 1_000_000) {
            return number_format($value / 1_000_000, 2).'M';
        }
        if ($value >= 1_000) {
            return number_format($value / 1_000, 1).'K';
        }

        return number_format($value, 0);
    }

    private function toPng(GdImage $im): string
    {
        ob_start();
        imagepng($im, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    /**
     * @param  list<string>  $candidates
     */
    private function findFont(array $candidates): ?string
    {
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}

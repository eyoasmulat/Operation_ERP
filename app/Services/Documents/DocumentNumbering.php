<?php

namespace App\Services\Documents;

use App\Models\DocumentType;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


final class DocumentNumbering
{
    public function issue(string $typeSlug, ?CarbonInterface $at = null): string
    {
        $at ??= Carbon::now();
        $typeCode = $this->typeCode($typeSlug);
        $period = $this->period($at);

        $sequence = DB::transaction(function () use ($typeCode, $period): int {
            DB::table('document_sequences')->insertOrIgnore([
                'type_code' => $typeCode, 'period' => $period, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $row = DB::table('document_sequences')->where('type_code', $typeCode)->where('period', $period)->lockForUpdate()->first();
            $next = (int) $row->last_number + 1;

            DB::table('document_sequences')->where('id', $row->id)->update(['last_number' => $next, 'updated_at' => now()]);

            return $next;
        });

        return $this->render($typeCode, $at, $sequence);
    }

    /** What the next number would look like, without using it (shown on the upload form). */
    public function preview(string $typeSlug, ?CarbonInterface $at = null): string
    {
        $at ??= Carbon::now();
        $typeCode = $this->typeCode($typeSlug);
        $last = (int) DB::table('document_sequences')->where('type_code', $typeCode)->where('period', $this->period($at))->value('last_number');

        return $this->render($typeCode, $at, $last + 1);
    }

    /** The company part of the number: the code from Settings, or one derived from the company name. */
    public function companyCode(): string
    {
        $explicit = $this->clean((string) config('documents.numbering.company_code', ''));

        if ($explicit !== '' && strtoupper($explicit) !== 'AUTO') {
            return strtoupper($explicit);
        }

        $name = trim((string) config('app.name', ''));
        $words = preg_split('/[^A-Za-z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return 'DOC';
        }

        // "AIT Technology" -> AIT (a leading acronym); "Acme Trading Company" -> ATC; "Acme" -> ACME.
        if (strlen($words[0]) <= 6 && $words[0] === strtoupper($words[0])) {
            return $words[0];
        }

        if (count($words) === 1) {
            return strtoupper(substr($words[0], 0, 6));
        }

        return strtoupper(substr(implode('', array_map(fn (string $w) => $w[0], $words)), 0, 6));
    }

    public function typeCode(string $slug): string
    {
        $code = DocumentType::query()->where('slug', $slug)->value('code');
        $code = $this->clean((string) ($code ?: ''));

        if ($code === '') {
            $code = $this->clean(Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $slug) ?: 'DOC'));
            $code = substr($code, 0, 4) ?: 'DOC';
        }

        return strtoupper($code);
    }

    /** A filename people recognise: AIT-SOP-202610-0007_v3.pdf. The stored file keeps a random private name. */
    public function downloadName(string $documentNumber, int $version, string $originalName): string
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $base = $this->clean($documentNumber) ?: 'document';

        return $base.'_v'.$version.($extension !== '' ? '.'.preg_replace('/[^a-z0-9]/', '', $extension) : '');
    }

    private function period(CarbonInterface $at): string
    {
        return match ((string) config('documents.numbering.reset', 'monthly')) {
            'yearly' => $at->format('Y'),
            'never' => 'all',
            default => $at->format('Y-m'),
        };
    }

    private function render(string $typeCode, CarbonInterface $at, int $sequence): string
    {
        $pattern = (string) config('documents.numbering.pattern', '{COMPANY}-{TYPE}-{YYYY}{MM}-{SEQ}');

        // {SEQ} is what makes a number unique; a pattern without it would repeat.
        if (! str_contains($pattern, '{SEQ}')) {
            $pattern .= '-{SEQ}';
        }

        $number = strtr($pattern, [
            '{COMPANY}' => $this->companyCode(),
            '{TYPE}' => $typeCode,
            '{YYYY}' => $at->format('Y'),
            '{YY}' => $at->format('y'),
            '{MM}' => $at->format('m'),
            '{SEQ}' => str_pad((string) $sequence, max(1, (int) config('documents.numbering.padding', 4)), '0', STR_PAD_LEFT),
        ]);

        return substr($this->clean($number), 0, 80);
    }

    /** Letters, digits, dash, dot and underscore only: safe in file names, URLs and audit entries. */
    private function clean(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/', '', $value) ?? '';
    }
}

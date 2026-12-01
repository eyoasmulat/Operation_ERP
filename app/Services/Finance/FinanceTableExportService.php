<?php

namespace App\Services\Finance;

use App\Support\BaseDataTableExportService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class FinanceTableExportService extends BaseDataTableExportService
{
    /** @var list<string> */
    private array $headers = [];

    private string $sheetTitle = 'Finance';

    /** @var Closure(Model): list<string|int|float|null> */
    private Closure $rowMapper;

    public function __construct()
    {
        $this->rowMapper = static fn (Model $model): array => [];
    }

    /**
     * Stream a Finance Eloquent query or collection as CSV or XLSX.
     *
     * @param  Builder<Model>|Collection<int, mixed>  $query
     * @param  list<string>  $headers
     * @param  Closure(Model): list<string|int|float|null>  $rowMapper
     */
    public function stream(
        Builder|Collection $query,
        string $format,
        string $filenamePrefix,
        string $sheetTitle,
        array $headers,
        Closure $rowMapper,
    ): StreamedResponse {
        $this->headers = $headers;
        $this->sheetTitle = $sheetTitle;
        $this->rowMapper = $rowMapper;

        $ext = strtolower($format) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = "{$filenamePrefix}-".now()->format('Y-m-d-His').".{$ext}";

        if ($ext === 'xlsx') {
            return $this->streamXlsx($query, $filename);
        }

        return $this->streamCsv($query, $filename);
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function sheetTitle(): string
    {
        return $this->sheetTitle;
    }

    public function row(Model $model): array
    {
        return ($this->rowMapper)($model);
    }
}

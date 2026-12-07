<?php

namespace Tests\Feature\Reports;

use App\Reports\ReportResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ReportPresentationTest extends TestCase
{
    public function test_report_payload_includes_charts_and_keeps_rows_for_the_table_endpoint(): void
    {
        $this->assertTrue(Route::has('reports.data'));

        $result = ReportResult::make()
            ->card('Open', 4, null, 'warn')
            ->card('Done', 6, null, 'good')
            ->card('Completion rate', '60%')
            ->section('By person', ['name' => 'Person', 'total' => 'Tasks'], [
                ['name' => ['text' => 'Ada', 'href' => '/employees/1'], 'total' => 2],
                ['name' => ['text' => 'Bo', 'href' => 'javascript:alert(1)'], 'total' => 10],
                ['name' => 'Cy', 'total' => 0],
            ]);

        $payload = $result->toArray();

        $this->assertArrayNotHasKey('rows', $payload['sections'][0]);
        $this->assertSame(3, $payload['sections'][0]['rowCount']);
        $this->assertSame('column', $payload['charts'][0]['kind']);
        $this->assertSame(['Open', 'Done'], array_column($payload['charts'][0]['points'], 'label'));
        $this->assertSame('donut', $payload['charts'][1]['kind']);
        $this->assertSame('Bo', $payload['charts'][1]['points'][0]['label']);
        $this->assertSame(10.0, $payload['charts'][1]['points'][0]['value']);

        $this->app->instance('request', Request::create('/reports/demo/data?' . $this->tableQuery([
            ['name', true, true],
            ['total', true, true],
        ], 'Ada'), 'GET'));

        $filtered = $result->toDataTable(0)->getData(true);

        $this->assertSame(3, $filtered['recordsTotal']);
        $this->assertSame(1, $filtered['recordsFiltered']);
        $this->assertSame('Ada', $filtered['data'][0]['name']);
        $this->assertSame('/employees/1', $filtered['data'][0]['_href_name']);
        $this->assertSame('2', $filtered['data'][0]['total']);

        $this->app->instance('request', Request::create('/reports/demo/data?' . $this->tableQuery([
            ['name', true, true],
            ['total', true, true],
        ], '', 1, 'desc'), 'GET'));

        $ordered = $result->toDataTable(0)->getData(true);

        $this->assertSame(['Bo', 'Ada', 'Cy'], array_column($ordered['data'], 'name'));
        $this->assertArrayNotHasKey('_href_name', $ordered['data'][0]);
        $this->assertSame(0, $result->toDataTable(3)->getData(true)['recordsTotal']);
    }

    public function test_grouped_chart_keeps_planned_beside_delivered(): void
    {
        $payload = ReportResult::make()
            ->skipSectionCharts()
            ->groupedChart('Planned versus delivered', [
                ['key' => 'commitments', 'label' => 'Weekly commitments', 'planned' => 10, 'delivered' => 7],
                ['label' => 'Project deliverables', 'planned' => 4, 'delivered' => 3],
            ])
            ->toArray();

        $chart = $payload['charts'][0];

        $this->assertSame('grouped', $chart['kind']);
        $this->assertSame('Planned versus delivered', $chart['title']);
        $this->assertSame('Weekly commitments', $chart['groups'][0]['label']);
        $this->assertSame(10.0, $chart['groups'][0]['planned']);
        $this->assertSame(7.0, $chart['groups'][0]['delivered']);
        $this->assertSame('1', $chart['groups'][1]['key']);
        $this->assertCount(1, $payload['charts']);
    }

    public function test_comparison_cards_keep_their_metadata_in_payload_and_csv(): void
    {
        $result = ReportResult::make()->card('Completion rate', '85%', null, 'good', [
            'previous' => '78%',
            'difference' => '+7 pp',
            'percentChange' => '+9%',
            'direction' => 'up',
            'tone' => 'good',
        ], 'Executive summary');

        $card = $result->toArray()['cards'][0];
        $this->assertSame('Executive summary', $card['group']);
        $this->assertSame('78%', $card['comparison']['previous']);

        $stream = fopen('php://temp', 'w+');
        $result->writeCsv($stream);
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        $this->assertStringContainsString('Previous period: 78%', $csv);
        $this->assertStringContainsString('Difference: +7 pp', $csv);
        $this->assertStringContainsString('Percentage change: +9%', $csv);
    }

    public function test_filter_section_rows_filters_matching_records(): void
    {
        $result = ReportResult::make()->section('Team', ['name' => 'Name', 'role' => 'Role'], [
            ['name' => 'Alice Johnson', 'role' => 'Engineer'],
            ['name' => 'Bob Smith', 'role' => 'Designer'],
            ['name' => 'Charlie Brown', 'role' => 'Product Manager'],
        ]);

        $this->assertCount(3, $result->sections[0]['rows']);

        $result->filterSectionRows(0, 'alice');
        $this->assertCount(1, $result->sections[0]['rows']);
        $this->assertSame('Alice Johnson', $result->sections[0]['rows'][0]['name']);

        $result->filterSectionRows(0, 'nonexistent');
        $this->assertCount(0, $result->sections[0]['rows']);
        $this->assertTrue($result->sections[0]['empty']);
    }

    public function test_write_xlsx_creates_valid_spreadsheet_archive(): void
    {
        $result = ReportResult::make()
            ->card('Active Projects', 12)
            ->section('Projects', ['code' => 'Code', 'name' => 'Project Name'], [
                ['code' => 'PRJ-001', 'name' => 'Alpha'],
                ['code' => 'PRJ-002', 'name' => 'Beta'],
            ]);

        $tempFile = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        $result->writeXlsx($tempFile, 0, ['title' => 'Project Status']);

        $this->assertFileExists($tempFile);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tempFile));
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('PRJ-001', $sheetXml);
        $this->assertStringContainsString('Alpha', $sheetXml);
        $zip->close();

        @unlink($tempFile);
    }

    /**
     * @param  list<array{0: string, 1?: bool, 2?: bool}>  $columns
     */
    private function tableQuery(array $columns, string $search = '', ?int $orderColumn = 0, string $dir = 'asc'): string
    {
        $query = [
            'draw' => 1,
            'start' => 0,
            'length' => 15,
            'columns' => array_map(fn(array $column) => [
                'data' => $column[0],
                'name' => $column[0],
                'searchable' => ($column[1] ?? true) ? 'true' : 'false',
                'orderable' => ($column[2] ?? true) ? 'true' : 'false',
                'search' => ['value' => '', 'regex' => 'false'],
            ], $columns),
            'search' => ['value' => $search, 'regex' => 'false'],
            'order' => [['column' => $orderColumn, 'dir' => $dir]],
        ];

        return http_build_query($query);
    }
}

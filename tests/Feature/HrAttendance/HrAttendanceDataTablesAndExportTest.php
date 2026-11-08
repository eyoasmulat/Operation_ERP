<?php

namespace Tests\Feature\HrAttendance;

use App\Authorization\DataScope;
use App\Jobs\Attendance\ExportAttendanceJob;
use App\Jobs\Leave\ExportLeaveJob;
use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class HrAttendanceDataTablesAndExportTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    private LeaveType $leaveType;

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();

        $this->unit = OrganizationalUnit::factory()->create();
        $this->admin = $this->staff(
            ['leave.view', 'leave.request', 'leave.approve', 'leave.manage_types', 'attendance.view', 'attendance.record', 'attendance.manage'],
            DataScope::All,
            $this->unit
        );

        $this->leaveType = LeaveType::factory()->create([
            'name' => 'Annual Leave',
            'code' => 'ANNUAL',
            'annual_days' => 20,
        ]);

        $this->activeDefaultSchedule();
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    public function test_leave_datatable_endpoint_returns_json(): void
    {
        $leave = $this->leaveFor($this->admin->employeeProfile, $this->leaveType, [
            'reason' => 'Rest and recreation',
            'status' => 'approved',
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('leave.data', ['year' => 2026]));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertStringContainsString('Annual Leave', $data[0]['type']);
    }

    public function test_leave_export_direct_csv_and_xlsx(): void
    {
        $this->leaveFor($this->admin->employeeProfile, $this->leaveType, [
            'reason' => 'Vacation',
            'status' => 'approved',
        ]);

        $csvResponse = $this->actingAs($this->admin)
            ->get(route('leave.export', ['format' => 'csv', 'year' => 2026]));

        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));

        $xlsxResponse = $this->actingAs($this->admin)
            ->get(route('leave.export', ['format' => 'xlsx', 'year' => 2026]));

        $xlsxResponse->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsxResponse->headers->get('content-type'));
    }

    public function test_leave_export_queue_dispatches_job(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->admin)
            ->get(route('leave.export', ['format' => 'csv', 'queue' => 1, 'year' => 2026]));

        $response->assertRedirect();
        Queue::assertPushed(ExportLeaveJob::class);
    }

    public function test_attendance_datatable_endpoint_returns_json(): void
    {
        AttendanceRecord::query()->create([
            'employee_profile_id' => $this->admin->employeeProfile->id,
            'work_date' => '2026-10-19',
            'status' => 'present',
            'check_in_at' => '2026-10-19 08:30:00',
            'check_out_at' => '2026-10-19 17:30:00',
            'source' => 'clock',
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('attendance.data', ['month' => '2026-10']));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertStringContainsString('present', $data[0]['status']);
    }

    public function test_attendance_export_direct_csv_and_xlsx(): void
    {
        AttendanceRecord::query()->create([
            'employee_profile_id' => $this->admin->employeeProfile->id,
            'work_date' => '2026-10-19',
            'status' => 'present',
            'source' => 'clock',
        ]);

        $csvResponse = $this->actingAs($this->admin)
            ->get(route('attendance.export', ['format' => 'csv', 'month' => '2026-10']));

        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));

        $xlsxResponse = $this->actingAs($this->admin)
            ->get(route('attendance.export', ['format' => 'xlsx', 'month' => '2026-10']));

        $xlsxResponse->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsxResponse->headers->get('content-type'));
    }

    public function test_attendance_export_queue_dispatches_job(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->admin)
            ->get(route('attendance.export', ['format' => 'csv', 'queue' => 1, 'month' => '2026-10']));

        $response->assertRedirect();
        Queue::assertPushed(ExportAttendanceJob::class);
    }

    public function test_leave_types_and_holidays_datatable_endpoints(): void
    {
        Holiday::query()->create([
            'name' => 'National Day',
            'date' => '2026-10-25',
        ]);

        $typesResponse = $this->actingAs($this->admin)
            ->getJson(route('leave.types.data'));

        $typesResponse->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $holidaysResponse = $this->actingAs($this->admin)
            ->getJson(route('leave.holidays.data', ['year' => 2026]));

        $holidaysResponse->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
    }
}

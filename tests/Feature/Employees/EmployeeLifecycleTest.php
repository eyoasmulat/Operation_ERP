<?php

namespace Tests\Feature\Employees;

use App\Authorization\DataScope;
use App\Models\EmployeeDocument;
use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeLifecycleEvent;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTrainingRecord;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmployeeLifecycleTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    /** @param  list<string>  $permissions */
    private function actor(array $permissions): User
    {
        return $this->userWithPermissions($permissions, DataScope::All);
    }

    private function yesterday(): string
    {
        return now()->subDay()->toDateString();
    }

    private function startOnboarding(User $actor, EmployeeProfile $employee, array $data = []): EmployeeLifecycleCase
    {
        $this->actingAs($actor)->post(route('employees.onboarding.start', $employee), $data)->assertSessionHasNoErrors();

        return EmployeeLifecycleCase::query()->where('employee_profile_id', $employee->id)->latest('id')->firstOrFail();
    }

    private function startOffboarding(User $actor, EmployeeProfile $employee, array $data = []): EmployeeLifecycleCase
    {
        $this->actingAs($actor)
            ->post(route('employees.offboarding.start', $employee), ['effective_date' => $this->yesterday(), ...$data])
            ->assertSessionHasNoErrors();

        return EmployeeLifecycleCase::query()->where('employee_profile_id', $employee->id)->latest('id')->firstOrFail();
    }

    public function test_a_new_employee_number_comes_from_the_shared_id_sequence_when_left_blank(): void
    {
        $actor = $this->actor(['employees.view', 'employees.create']);
        $unit = OrganizationalUnit::factory()->create();

        $payload = [
            'full_name' => 'Ada First',
            'work_email' => 'ada.first@example.com',
            'job_title' => 'Analyst',
            'employment_path' => 'active',
            'organizational_unit_id' => $unit->id,
        ];

        $this->actingAs($actor)->post(route('employees.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($actor)->post(route('employees.store'), [...$payload, 'full_name' => 'Ben Second'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employee_profiles', ['full_name' => 'Ada First', 'employee_number' => 'EMP-0001']);
        $this->assertDatabaseHas('employee_profiles', ['full_name' => 'Ben Second', 'employee_number' => 'EMP-0002']);
    }

    public function test_onboarding_cannot_be_started_without_permission(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $viewer = $this->actor(['employees.view', 'employees.update']);

        $this->actingAs($viewer)->post(route('employees.onboarding.start', $employee))->assertForbidden();

        $this->assertDatabaseCount('employee_lifecycle_cases', 0);
    }

    public function test_offboarding_requires_a_last_working_day(): void
    {
        $hr = $this->actor(['employees.view', 'employees.offboard']);
        $employee = EmployeeProfile::factory()->create();

        $this->actingAs($hr)
            ->post(route('employees.offboarding.start', $employee))
            ->assertSessionHasErrors([
                'effective_date' => 'The effective date field is required.',
            ]);

        $this->assertDatabaseCount('employee_lifecycle_cases', 0);
    }

    public function test_onboarding_cannot_start_without_unit_and_job_title(): void
    {
        $hr = $this->actor(['employees.view', 'employees.onboard']);
        $employee = EmployeeProfile::factory()->create([
            'employment_status' => 'onboarding',
            'job_title' => null,
            'organizational_unit_id' => null,
        ]);

        $this->actingAs($hr)
            ->post(route('employees.onboarding.start', $employee))
            ->assertSessionHasErrors('access');

        $this->assertDatabaseCount('employee_lifecycle_cases', 0);
    }

    public function test_onboarding_tracks_steps_and_completes_when_ready(): void
    {
        $hr = $this->actor(['employees.view', 'employees.onboard']);
        $unit = OrganizationalUnit::factory()->create();
        $employee = EmployeeProfile::factory()->create([
            'employment_status' => 'active',
            'job_title' => 'Analyst',
            'organizational_unit_id' => $unit->id,
        ]);

        $case = $this->startOnboarding($hr, $employee, ['effective_date' => '2026-11-01']);

        $this->assertSame('onboarding', $employee->fresh()->employment_status);

        $this->actingAs($hr)->post(route('employees.lifecycle.steps.store', [$employee, $case]), ['title' => 'Collect contract'])->assertSessionHasNoErrors();
        $step = $case->steps()->firstOrFail();

        // A required step is outstanding.
        $this->actingAs($hr)->post(route('employees.lifecycle.complete', [$employee, $case]))->assertSessionHasErrors('access');
        $this->assertTrue($case->fresh()->isOpen());

        $this->actingAs($hr)->post(route('employees.lifecycle.steps.toggle', [$employee, $case, $step]))->assertSessionHasNoErrors();

        $this->actingAs($hr)->post(route('employees.lifecycle.complete', [$employee, $case]))->assertSessionHasNoErrors();

        $employee->refresh();
        $this->assertSame('active', $employee->employment_status);
        $this->assertSame('2026-11-01', $employee->start_date->toDateString());
        $this->assertSame(EmployeeLifecycleCase::COMPLETED, $case->fresh()->status);
        $this->assertTrue(EmployeeLifecycleEvent::query()->where('action', 'lifecycle.completed')->exists());
    }

    public function test_cancelling_onboarding_flashes_cancelled_not_started(): void
    {
        $hr = $this->actor(['employees.view', 'employees.onboard']);
        $employee = EmployeeProfile::factory()->create([
            'job_title' => 'Analyst',
            'organizational_unit_id' => OrganizationalUnit::factory()->create()->id,
        ]);

        $case = $this->startOnboarding($hr, $employee);

        $this->actingAs($hr)
            ->post(route('employees.lifecycle.cancel', [$employee, $case]))
            ->assertSessionHas('status', 'Onboarding cancelled.');

        $this->assertSame(EmployeeLifecycleCase::CANCELLED, $case->fresh()->status);
        $this->assertSame('onboarding', $employee->fresh()->employment_status);
    }

    public function test_offboarding_deactivates_the_login_and_keeps_every_record(): void
    {
        $hr = $this->actor(['employees.view', 'employees.offboard', 'accounts.deactivate']);
        $login = User::factory()->create();
        $employee = EmployeeProfile::factory()->create(['user_id' => $login->id]);

        $case = $this->startOffboarding($hr, $employee);

        // Nothing changes until it is completed.
        $this->assertFalse($login->fresh()->isDeactivated());

        $this->actingAs($hr)->post(route('employees.lifecycle.complete', [$employee, $case]))->assertSessionHasNoErrors();

        $this->assertTrue($login->fresh()->isDeactivated());

        $employee->refresh();
        $this->assertFalse($employee->trashed());
        $this->assertSame('terminated', $employee->employment_status);
        $this->assertSame($this->yesterday(), $employee->end_date->toDateString());
        $this->assertSame($login->id, $employee->user_id);
        $this->assertSame(EmployeeLifecycleCase::COMPLETED, $case->fresh()->status);
        $this->assertGreaterThanOrEqual(2, EmployeeLifecycleEvent::query()->where('employee_profile_id', $employee->id)->count());
    }

    public function test_offboarding_a_person_with_a_login_needs_the_right_to_deactivate_accounts(): void
    {
        $hr = $this->actor(['employees.view', 'employees.offboard']);
        $login = User::factory()->create();
        $employee = EmployeeProfile::factory()->create(['user_id' => $login->id]);

        $case = $this->startOffboarding($hr, $employee);

        $this->actingAs($hr)->post(route('employees.lifecycle.complete', [$employee, $case]))->assertForbidden();

        $this->assertFalse($login->fresh()->isDeactivated());
        $this->assertTrue($case->fresh()->isOpen());
    }

    public function test_offboarding_cannot_complete_before_the_last_working_day(): void
    {
        $hr = $this->actor(['employees.view', 'employees.offboard', 'accounts.deactivate']);
        $employee = EmployeeProfile::factory()->create();

        $case = $this->startOffboarding($hr, $employee, ['effective_date' => now()->addDays(5)->toDateString()]);

        $this->actingAs($hr)->post(route('employees.lifecycle.complete', [$employee, $case]))->assertSessionHasErrors('access');

        $this->assertSame('active', $employee->fresh()->employment_status);
    }

    public function test_offboarding_is_blocked_while_active_people_still_report_to_the_leaver(): void
    {
        $hr = $this->actor(['employees.view', 'employees.offboard', 'accounts.deactivate']);
        $manager = EmployeeProfile::factory()->create();
        EmployeeProfile::factory()->create(['reporting_manager_id' => $manager->id]);

        $case = $this->startOffboarding($hr, $manager);

        $this->actingAs($hr)->post(route('employees.lifecycle.complete', [$manager, $case]))->assertSessionHasErrors('access');

        $this->assertSame('active', $manager->fresh()->employment_status);
    }

    public function test_only_one_process_of_a_kind_can_be_open_and_it_can_be_cancelled(): void
    {
        $hr = $this->actor(['employees.view', 'employees.offboard']);
        $employee = EmployeeProfile::factory()->create();

        $case = $this->startOffboarding($hr, $employee);

        $this->actingAs($hr)
            ->post(route('employees.offboarding.start', $employee), ['effective_date' => $this->yesterday()])
            ->assertSessionHasErrors('access');

        $this->actingAs($hr)->post(route('employees.lifecycle.cancel', [$employee, $case]))->assertSessionHasNoErrors();

        $this->assertSame(EmployeeLifecycleCase::CANCELLED, $case->fresh()->status);
        $this->assertSame('active', $employee->fresh()->employment_status);
    }

    public function test_the_departure_reason_is_restricted_and_encrypted(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $without = $this->actor(['employees.view', 'employees.offboard']);
        $with = $this->actor(['employees.view', 'employees.offboard', 'employees.view_departure_reason']);

        $this->actingAs($without)
            ->post(route('employees.offboarding.start', $employee), ['effective_date' => $this->yesterday(), 'reason' => 'Resigned'])
            ->assertForbidden();

        $case = $this->startOffboarding($with, $employee, ['reason' => 'Resigned']);

        $this->assertNotSame('Resigned', $case->getRawOriginal('reason'));

        $this->actingAs($without)->get(route('employees.show', $employee))
            ->assertInertia(fn (Assert $page) => $page->where('hr.cases.0.reason', null)->where('hr.can.viewDepartureReason', false));

        $this->actingAs($with)->get(route('employees.show', $employee))
            ->assertInertia(fn (Assert $page) => $page->where('hr.cases.0.reason', 'Resigned'));
    }

    public function test_training_records_need_permission_and_are_soft_deleted(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $viewer = $this->actor(['employees.view']);
        $hr = $this->actor(['employees.view', 'employees.manage_training']);
        $payload = ['kind' => 'qualification', 'title' => 'First aid', 'completed_on' => '2026-01-10', 'expires_on' => '2028-01-10'];

        $this->actingAs($viewer)->post(route('employees.training.store', $employee), $payload)->assertForbidden();

        $this->actingAs($hr)->post(route('employees.training.store', $employee), $payload)->assertSessionHasNoErrors();
        $record = EmployeeTrainingRecord::query()->firstOrFail();

        $this->actingAs($hr)->delete(route('employees.training.destroy', [$employee, $record]))->assertSessionHasNoErrors();

        $this->assertSoftDeleted('employee_training_records', ['id' => $record->id]);
    }

    public function test_employment_documents_are_private_and_authorized(): void
    {
        Storage::fake('local');

        $employee = EmployeeProfile::factory()->create();
        $viewer = $this->actor(['employees.view']);
        $hr = $this->actor(['employees.view', 'employees.view_documents', 'employees.manage_documents']);

        $this->actingAs($viewer)
            ->post(route('employees.documents.store', $employee), ['category' => 'contract', 'title' => 'Contract', 'file' => UploadedFile::fake()->create('c.pdf', 50, 'application/pdf')])
            ->assertForbidden();

        $this->actingAs($hr)
            ->post(route('employees.documents.store', $employee), ['category' => 'contract', 'title' => 'Contract', 'file' => UploadedFile::fake()->create('c.pdf', 50, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $document = EmployeeDocument::query()->firstOrFail();
        Storage::disk('local')->assertExists($document->path);

        $this->actingAs($viewer)->get(route('employees.documents.download', [$employee, $document]))->assertForbidden();
        $this->actingAs($viewer)->get(route('employees.show', $employee))->assertInertia(fn (Assert $page) => $page->where('hr.documents', null));

        $this->actingAs($hr)->get(route('employees.documents.download', [$employee, $document]))->assertOk();

        $this->actingAs($hr)->delete(route('employees.documents.destroy', [$employee, $document]))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('employee_documents', ['id' => $document->id]);
        Storage::disk('local')->assertExists($document->path);
    }

    public function test_documents_reject_unsupported_file_types(): void
    {
        Storage::fake('local');

        $employee = EmployeeProfile::factory()->create();
        $hr = $this->actor(['employees.view', 'employees.manage_documents']);

        $this->actingAs($hr)
            ->post(route('employees.documents.store', $employee), ['category' => 'misc', 'title' => 'Script', 'file' => UploadedFile::fake()->create('x.exe', 10)])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('employee_documents', 0);
    }
}

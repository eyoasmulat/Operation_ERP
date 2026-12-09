<?php

namespace Tests\Feature\Employees;

use App\Authorization\DataScope;
use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeLifecycleTemplate;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmployeeLifecycleTemplateTest extends TestCase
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

    /**
     * @param  list<array{title: string, is_required?: bool}>  $steps
     * @return array<string, mixed>
     */
    private function templatePayload(array $extra = [], array $steps = [['title' => 'Collect ID', 'is_required' => true], ['title' => 'Welcome pack', 'is_required' => false]]): array
    {
        return [
            'type' => EmployeeLifecycleCase::ONBOARDING,
            'name' => 'Standard onboarding',
            'code' => 'STD_ONB',
            'description' => 'Default new-hire list',
            'is_default' => true,
            'steps' => $steps,
            ...$extra,
        ];
    }

    public function test_templates_require_the_manage_permission(): void
    {
        $viewer = $this->actor(['employees.view']);

        $this->actingAs($viewer)->get(route('employees.lifecycle-templates.index'))->assertForbidden();
        $this->actingAs($viewer)->post(route('employees.lifecycle-templates.store'), $this->templatePayload())->assertForbidden();
    }

    public function test_an_authorized_user_creates_and_edits_a_template(): void
    {
        $admin = $this->actor(['employees.view', 'employees.manage_lifecycle_templates']);

        $this->actingAs($admin)
            ->post(route('employees.lifecycle-templates.store'), $this->templatePayload())
            ->assertRedirect(route('employees.lifecycle-templates.index'))
            ->assertSessionHasNoErrors();

        $template = EmployeeLifecycleTemplate::query()->firstOrFail();
        $this->assertTrue($template->is_default);
        $this->assertCount(2, $template->steps);
        $this->assertFalse($template->steps()->where('title', 'Welcome pack')->firstOrFail()->is_required);

        $this->actingAs($admin)
            ->put(route('employees.lifecycle-templates.update', $template), $this->templatePayload([
                'name' => 'Standard onboarding v2',
                'code' => 'STD_ONB',
                'is_default' => true,
            ], [
                ['title' => 'Laptop ready', 'is_required' => true],
            ]))
            ->assertSessionHasNoErrors();

        $template->refresh()->load('steps');
        $this->assertSame('Standard onboarding v2', $template->name);
        $this->assertCount(1, $template->steps);
        $this->assertSame('Laptop ready', $template->steps->first()->title);
    }

    public function test_only_one_default_template_exists_per_process_type(): void
    {
        $admin = $this->actor(['employees.view', 'employees.manage_lifecycle_templates']);

        $this->actingAs($admin)->post(route('employees.lifecycle-templates.store'), $this->templatePayload())->assertSessionHasNoErrors();
        $first = EmployeeLifecycleTemplate::query()->firstOrFail();

        $this->actingAs($admin)->post(route('employees.lifecycle-templates.store'), $this->templatePayload([
            'name' => 'Contractor onboarding',
            'code' => 'CON_ONB',
            'is_default' => true,
        ]))->assertSessionHasNoErrors();

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue(EmployeeLifecycleTemplate::query()->where('code', 'CON_ONB')->firstOrFail()->is_default);
    }

    public function test_default_template_cannot_be_deactivated(): void
    {
        $admin = $this->actor(['employees.view', 'employees.manage_lifecycle_templates']);

        $this->actingAs($admin)->post(route('employees.lifecycle-templates.store'), $this->templatePayload())->assertSessionHasNoErrors();
        $template = EmployeeLifecycleTemplate::query()->firstOrFail();

        $this->actingAs($admin)
            ->post(route('employees.lifecycle-templates.deactivate', $template))
            ->assertSessionHasErrors('access');

        $this->assertTrue($template->fresh()->is_active);
    }

    public function test_starting_onboarding_copies_template_steps_and_keeps_optional_open_on_complete(): void
    {
        $admin = $this->actor(['employees.view', 'employees.manage_lifecycle_templates', 'employees.onboard']);
        $unit = OrganizationalUnit::factory()->create();

        $this->actingAs($admin)->post(route('employees.lifecycle-templates.store'), $this->templatePayload())->assertSessionHasNoErrors();
        $template = EmployeeLifecycleTemplate::query()->firstOrFail();

        $employee = EmployeeProfile::factory()->create([
            'employment_status' => 'onboarding',
            'job_title' => 'Analyst',
            'organizational_unit_id' => $unit->id,
        ]);

        $this->actingAs($admin)
            ->post(route('employees.onboarding.start', $employee), ['template_id' => $template->id])
            ->assertSessionHasNoErrors();

        $case = EmployeeLifecycleCase::query()->where('employee_profile_id', $employee->id)->firstOrFail();
        $this->assertSame($template->id, $case->employee_lifecycle_template_id);
        $this->assertCount(2, $case->steps);

        $required = $case->steps()->where('is_required', true)->firstOrFail();
        $optional = $case->steps()->where('is_required', false)->firstOrFail();

        $this->actingAs($admin)->post(route('employees.lifecycle.complete', [$employee, $case]))->assertSessionHasErrors('access');

        $this->actingAs($admin)->post(route('employees.lifecycle.steps.toggle', [$employee, $case, $required]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('employees.lifecycle.complete', [$employee, $case]))->assertSessionHasNoErrors();

        $this->assertSame('completed', $case->fresh()->status);
        $this->assertSame('active', $employee->fresh()->employment_status);
        $this->assertNull($optional->fresh()->completed_at);
    }

    public function test_blank_checklist_starts_with_no_steps_even_when_a_default_exists(): void
    {
        $admin = $this->actor(['employees.view', 'employees.manage_lifecycle_templates', 'employees.onboard']);

        $this->actingAs($admin)->post(route('employees.lifecycle-templates.store'), $this->templatePayload())->assertSessionHasNoErrors();

        $employee = EmployeeProfile::factory()->create([
            'employment_status' => 'active',
            'job_title' => 'Analyst',
            'organizational_unit_id' => OrganizationalUnit::factory()->create()->id,
        ]);

        $this->actingAs($admin)
            ->post(route('employees.onboarding.start', $employee), ['template_id' => null])
            ->assertSessionHasNoErrors();

        $case = EmployeeLifecycleCase::query()->where('employee_profile_id', $employee->id)->firstOrFail();
        $this->assertNull($case->employee_lifecycle_template_id);
        $this->assertCount(0, $case->steps);
    }

    public function test_creating_an_employee_with_needs_onboarding_sets_status_without_starting_a_case(): void
    {
        $creator = $this->actor(['employees.view', 'employees.create']);

        $unit = OrganizationalUnit::factory()->create();

        $this->actingAs($creator)
            ->post(route('employees.store'), [
                'full_name' => 'New Joiner',
                'work_email' => 'new.joiner@example.com',
                'job_title' => 'Trainee',
                'employment_path' => 'onboarding',
                'organizational_unit_id' => $unit->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employee_profiles', [
            'full_name' => 'New Joiner',
            'employment_status' => 'onboarding',
            'job_title' => 'Trainee',
            'organizational_unit_id' => $unit->id,
        ]);
        $this->assertDatabaseCount('employee_lifecycle_cases', 0);
    }

    public function test_template_index_is_available_to_managers(): void
    {
        $admin = $this->actor(['employees.view', 'employees.manage_lifecycle_templates']);

        $this->actingAs($admin)
            ->get(route('employees.lifecycle-templates.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('employees/lifecycle-templates/index')
                ->has('templates')
                ->has('types'));
    }
}

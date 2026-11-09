<?php

namespace Tests\Feature\Crm;

use App\Models\CrmSchool;
use App\Models\CrmSchoolChecklistItem;
use App\Models\User;
use App\Notifications\CrmChecklistItemDue;
use App\Services\Crm\SchoolChecklistReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CrmChecklistReminderTest extends TestCase
{
    use RefreshDatabase;

    private function school(array $overrides = []): CrmSchool
    {
        return CrmSchool::query()->create([
            'number' => 'SCH-'.uniqid(),
            'name' => 'Reminder Test School',
            ...$overrides,
        ]);
    }

    private function item(CrmSchool $school, array $overrides = []): CrmSchoolChecklistItem
    {
        return CrmSchoolChecklistItem::query()->create([
            'school_id' => $school->id,
            'stage_key' => 'kickoff',
            'title' => 'Send kickoff agenda',
            'status' => 'pending',
            // Window open: due_date - remind_days_before <= today.
            'due_date' => now()->addDays(2)->toDateString(),
            'remind_days_before' => 3,
            ...$overrides,
        ]);
    }

    public function test_due_item_notifies_assignee_once(): void
    {
        Notification::fake();
        $assignee = User::factory()->create();
        $school = $this->school();
        $this->item($school, ['assigned_to_user_id' => $assignee->id]);

        $service = app(SchoolChecklistReminderService::class);
        $first = $service->run();
        $second = $service->run();

        $this->assertSame(1, $first['reminded']);
        $this->assertSame(0, $second['reminded']);
        Notification::assertSentToTimes($assignee, CrmChecklistItemDue::class, 1);
    }

    public function test_items_outside_window_or_closed_are_ignored(): void
    {
        Notification::fake();
        $assignee = User::factory()->create();
        $school = $this->school();

        // Window not open yet (due in 10 days, remind 1 day before).
        $this->item($school, [
            'assigned_to_user_id' => $assignee->id,
            'due_date' => now()->addDays(10)->toDateString(),
            'remind_days_before' => 1,
        ]);
        $this->item($school, ['assigned_to_user_id' => $assignee->id, 'status' => 'completed']);
        $this->item($school, ['assigned_to_user_id' => $assignee->id, 'status' => 'skipped']);
        $this->item($school, ['assigned_to_user_id' => $assignee->id, 'due_date' => null]);

        $this->assertSame(0, app(SchoolChecklistReminderService::class)->run()['reminded']);
        Notification::assertNothingSent();
    }

    public function test_unassigned_item_falls_back_to_school_sales_owner(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $school = $this->school(['sales_owner_id' => $owner->id]);
        $this->item($school);

        app(SchoolChecklistReminderService::class)->run();

        Notification::assertSentTo($owner, CrmChecklistItemDue::class, 1);
    }

    public function test_deactivated_recipient_is_skipped_until_reassigned(): void
    {
        Notification::fake();
        $deactivated = User::factory()->create();
        $deactivated->forceFill(['deactivated_at' => now()])->save();
        $school = $this->school();
        $item = $this->item($school, ['assigned_to_user_id' => $deactivated->id]);

        $first = app(SchoolChecklistReminderService::class)->run();

        $this->assertSame(1, $first['skipped']);
        Notification::assertNothingSent();
        $this->assertNull($item->fresh()->reminded_at);

        $active = User::factory()->create();
        $item->forceFill(['assigned_to_user_id' => $active->id])->save();
        app(SchoolChecklistReminderService::class)->run();

        Notification::assertSentTo($active, CrmChecklistItemDue::class, 1);
    }

    public function test_command_runs_successfully(): void
    {
        Notification::fake();
        $school = $this->school();
        $this->item($school, ['assigned_to_user_id' => User::factory()->create()->id]);

        $this->artisan('crm:dispatch-checklist-reminders')
            ->expectsOutputToContain('Reminded:')
            ->assertSuccessful();
    }
}

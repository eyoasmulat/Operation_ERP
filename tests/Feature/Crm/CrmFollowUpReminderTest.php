<?php

namespace Tests\Feature\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\User;
use App\Notifications\CrmFollowUpDue;
use App\Services\Crm\FollowUpReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CrmFollowUpReminderTest extends TestCase
{
    use RefreshDatabase;

    private function followUp(User $owner, User $assignee, array $overrides = []): Activity
    {
        return Activity::query()->create([
            'number' => 'ACT-'.uniqid(),
            'type' => ActivityType::FollowUp,
            'subject' => 'Call back',
            'status' => ActivityStatus::Open,
            'due_at' => now()->subHour(),
            'related_type' => CrmEntityType::Lead,
            'related_id' => 1,
            'owner_id' => $owner->id,
            'assigned_to_id' => $assignee->id,
            ...$overrides,
        ]);
    }

    public function test_due_follow_up_notifies_assignee_once(): void
    {
        Notification::fake();
        [$owner, $assignee] = [User::factory()->create(), User::factory()->create()];
        $this->followUp($owner, $assignee);

        $service = app(FollowUpReminderService::class);
        $first = $service->run();
        $second = $service->run();

        $this->assertSame(1, $first['reminded']);
        $this->assertSame(0, $second['reminded']);
        Notification::assertSentToTimes($assignee, CrmFollowUpDue::class, 1);
    }

    public function test_completed_and_future_follow_ups_are_ignored(): void
    {
        Notification::fake();
        [$owner, $assignee] = [User::factory()->create(), User::factory()->create()];
        $this->followUp($owner, $assignee, ['status' => ActivityStatus::Completed]);
        $this->followUp($owner, $assignee, ['due_at' => now()->addDay()]);

        $this->assertSame(0, app(FollowUpReminderService::class)->run()['reminded']);
        Notification::assertNothingSent();
    }

    public function test_overdue_follow_up_escalates_to_owner_once(): void
    {
        Notification::fake();
        [$owner, $assignee] = [User::factory()->create(), User::factory()->create()];
        $this->followUp($owner, $assignee, ['due_at' => now()->subDays(2)]);

        $service = app(FollowUpReminderService::class);
        $this->assertSame(1, $service->run()['escalated']);
        $this->assertSame(0, $service->run()['escalated']);
        Notification::assertSentToTimes($owner, CrmFollowUpDue::class, 1);
    }
}

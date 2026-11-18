<?php

namespace Tests\Feature;

use App\Authorization\DataScope;
use App\Models\Meeting;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MeetingStatusKeepsStartsAtTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function admin(): User
    {
        return $this->userWithPermissions([
            'meetings.view', 'meetings.create', 'meetings.update', 'meetings.change_status',
        ], DataScope::All);
    }

    public function test_changing_status_to_scheduled_does_not_rewrite_the_scheduled_date(): void
    {
        $admin = $this->admin();
        $unit = OrganizationalUnit::factory()->create();

        $this->actingAs($admin)->post('/meetings', [
            'title' => 'Future planning session',
            'starts_at' => '2027-03-15 10:00:00',
            'ends_at' => '2027-03-15 11:00:00',
            'organizational_unit_id' => $unit->id,
            'project_id' => null,
            'participants' => [],
        ])->assertRedirect();

        $meeting = Meeting::query()->latest('id')->firstOrFail();

        $this->assertSame('draft', $meeting->status);
        $this->assertSame('2027-03-15 10:00:00', $meeting->starts_at->toDateTimeString());

        $this->actingAs($admin)->post("/meetings/{$meeting->id}/status", [
            'status' => 'scheduled',
        ])->assertRedirect();

        $meeting->refresh();

        $this->assertSame('scheduled', $meeting->status);
        $this->assertSame(
            '2027-03-15 10:00:00',
            $meeting->starts_at->toDateTimeString(),
            'Changing the status must not move the meeting to the current time.'
        );
        $this->assertSame('2027-03-15 11:00:00', $meeting->ends_at->toDateTimeString());
    }

    /**
     * MariaDB with explicit_defaults_for_timestamp=OFF gives the first `timestamp` column of a
     * table `ON UPDATE current_timestamp()` unless a default is declared explicitly, which
     * silently rewrites starts_at on every row update. SQLite has no equivalent concept, so
     * this can only be asserted when the suite runs against MySQL/MariaDB.
     */
    public function test_meetings_starts_at_has_no_on_update_current_timestamp_clause(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires the MySQL/MariaDB driver (SQLite cannot express ON UPDATE).');
        }

        $columns = collect(DB::select('SHOW COLUMNS FROM meetings'))->keyBy('Field');
        $extra = (string) $columns['starts_at']->Extra;

        $this->assertStringNotContainsStringIgnoringCase('on update', $extra);
    }
}

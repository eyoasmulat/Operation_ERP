<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/** Needs PostgreSQL: the protection is a database trigger. */
class AuditAppendOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL: the protection is a database trigger.');
        }
    }

    private function entry(): int
    {
        activity('test')->causedBy(User::factory()->create())->log('entry');

        return (int) DB::table('activity_log')->where('description', 'entry')->value('id');
    }

    public function test_raw_update_delete_and_truncate_are_rejected_by_the_database(): void
    {
        $id = $this->entry();

        foreach ([
            fn () => DB::update('update activity_log set description = ? where id = ?', ['tampered', $id]),
            fn () => DB::delete('delete from activity_log where id = ?', [$id]),
            fn () => DB::table('activity_log')->where('id', $id)->update(['description' => 'tampered']),
        ] as $attempt) {
            // Each attempt runs in a savepoint so the aborted statement does not poison the test transaction.
            DB::beginTransaction();

            try {
                $attempt();
                $this->fail('The database accepted a change to the audit log.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('activity_log is append-only', $e->getMessage());
            } finally {
                DB::rollBack();
            }
        }

        DB::beginTransaction();

        try {
            DB::statement('TRUNCATE activity_log');
            $this->fail('TRUNCATE must be rejected.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('activity_log is append-only', $e->getMessage());
        } finally {
            DB::rollBack();
        }

        $this->assertSame('entry', DB::table('activity_log')->where('id', $id)->value('description'));
    }

    public function test_the_model_still_refuses_changes_and_inserting_still_works(): void
    {
        $this->entry();
        $log = AuditLog::query()->where('description', 'entry')->firstOrFail();

        $this->expectException(LogicException::class);
        $log->update(['description' => 'tampered']);
    }

    public function test_deleting_through_the_model_is_refused(): void
    {
        $this->entry();

        $this->expectException(LogicException::class);
        AuditLog::query()->where('description', 'entry')->firstOrFail()->delete();
    }

    public function test_the_reserved_switch_allows_a_change_inside_one_transaction_only(): void
    {
        $id = $this->entry();

        DB::transaction(function () use ($id): void {
            DB::statement("SET LOCAL audit.allow_mutation = 'on'");
            DB::update('update activity_log set description = ? where id = ?', ['changed', $id]);
        });

        $this->assertSame('changed', DB::table('activity_log')->where('id', $id)->value('description'));

        DB::beginTransaction();

        try {
            DB::update('update activity_log set description = ? where id = ?', ['again', $id]);
            $this->fail('The switch must not outlive its transaction.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        } finally {
            DB::rollBack();
        }
    }
}

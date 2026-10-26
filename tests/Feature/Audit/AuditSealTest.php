<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditSealTest extends TestCase
{
    use RefreshDatabase;

    private function entriesOn(int $daysAgo, int $count = 3): void
    {
        foreach (range(1, $count) as $n) {
            activity('task')->event('task.status_changed')->createdAt(now()->subDays($daysAgo)->setTime(10, $n))->log("entry {$daysAgo}-{$n}");
        }
    }

    private function requiresPostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL: the tamper switch and triggers are Postgres-only.');
        }
    }

    private function seal(): void
    {
        $this->artisan('audit:seal', ['--date' => now()->subDay()->toDateString()])->assertExitCode(0);
    }

    public function test_sealing_and_verifying_clean_data_passes_and_is_idempotent(): void
    {
        $this->entriesOn(3);
        $this->entriesOn(2);
        $this->seal();

        $this->assertGreaterThanOrEqual(3, DB::table('audit_seals')->count());
        $count = DB::table('audit_seals')->count();

        $this->seal();
        $this->assertSame($count, DB::table('audit_seals')->count());

        $this->artisan('audit:verify')->assertExitCode(0);
        $this->assertTrue(AuditLog::query()->where('event', 'audit.verified')->exists());
    }

    public function test_the_seals_are_chained_and_empty_days_get_a_seal(): void
    {
        $this->entriesOn(4);
        $this->entriesOn(2);
        $this->seal();

        $seals = DB::table('audit_seals')->orderBy('period_date')->get();
        $empty = $seals->firstWhere('row_count', 0);

        $this->assertNotNull($empty, 'A day without entries still gets a seal so missing days are detectable.');
        $this->assertNull($seals->first()->prev_seal_hash);
        $this->assertSame($seals[0]->seal_hash, $seals[1]->prev_seal_hash);
    }

    public function test_a_changed_entry_makes_verification_fail_and_raises_a_critical_event(): void
    {
        $this->requiresPostgres();

        $this->entriesOn(3);
        $this->seal();

        $id = (int) DB::table('activity_log')->where('description', 'entry 3-2')->value('id');

        DB::transaction(function () use ($id): void {
            DB::statement("SET LOCAL audit.allow_mutation = 'on'");
            DB::table('activity_log')->where('id', $id)->update(['description' => 'edited behind the trigger']);
        });

        $this->artisan('audit:verify')->assertExitCode(1);

        $failure = AuditLog::query()->where('event', 'audit.verification_failed')->firstOrFail();
        $this->assertSame('critical', $failure->severity);
        $this->assertSame(now()->subDays(3)->toDateString(), $failure->attribute_changes['attributes']['day']);
    }

    public function test_a_deleted_entry_is_detected(): void
    {
        $this->requiresPostgres();

        $this->entriesOn(3);
        $this->seal();

        DB::transaction(function (): void {
            DB::statement("SET LOCAL audit.allow_mutation = 'on'");
            DB::table('activity_log')->where('description', 'entry 3-1')->delete();
        });

        $this->artisan('audit:verify')->assertExitCode(1);
    }

    public function test_a_missing_seal_day_is_detected(): void
    {
        $this->requiresPostgres();

        $this->entriesOn(4);
        $this->entriesOn(2);
        $this->seal();

        DB::transaction(function (): void {
            DB::statement("SET LOCAL audit.allow_mutation = 'on'");
            DB::table('audit_seals')->where('period_date', now()->subDays(3)->toDateString())->delete();
        });

        $this->artisan('audit:verify')->assertExitCode(1);
    }

    public function test_the_current_day_cannot_be_sealed(): void
    {
        $this->artisan('audit:seal', ['--date' => now()->toDateString()])->assertExitCode(1);
    }

    public function test_the_seal_table_is_append_only(): void
    {
        $this->requiresPostgres();

        $this->entriesOn(2);
        $this->seal();

        $this->expectException(QueryException::class);
        DB::table('audit_seals')->update(['seal_hash' => str_repeat('0', 64)]);
    }

    public function test_verify_passes_with_no_seals_yet(): void
    {
        User::factory()->create();
        $this->artisan('audit:verify')->assertExitCode(0);
    }
}

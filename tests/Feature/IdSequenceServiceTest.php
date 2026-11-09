<?php

namespace Tests\Feature;

use App\Services\IdSequenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class IdSequenceServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['id_sequences' => [
            'lead' => ['prefix' => 'LEAD', 'padding' => 4, 'yearly' => true],
            'customer' => ['prefix' => 'CUST', 'padding' => 4, 'yearly' => true],
            'ref' => ['prefix' => 'REF', 'padding' => 3, 'yearly' => false],
        ]]);

        Carbon::setTestNow('2026-10-18 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_first_number_starts_at_one(): void
    {
        $this->assertSame('LEAD-2026-0001', app(IdSequenceService::class)->next('lead'));
    }

    public function test_numbers_increase_without_gaps(): void
    {
        $service = app(IdSequenceService::class);

        $this->assertSame('LEAD-2026-0001', $service->next('lead'));
        $this->assertSame('LEAD-2026-0002', $service->next('lead'));
        $this->assertSame('LEAD-2026-0003', $service->next('lead'));
    }

    public function test_keys_count_independently(): void
    {
        $service = app(IdSequenceService::class);

        $service->next('lead');
        $service->next('lead');

        $this->assertSame('CUST-2026-0001', $service->next('customer'));
    }

    public function test_yearly_sequence_restarts_in_a_new_year(): void
    {
        $service = app(IdSequenceService::class);

        $service->next('lead');
        Carbon::setTestNow('2027-01-02 09:00:00');

        $this->assertSame('LEAD-2027-0001', $service->next('lead'));
    }

    public function test_non_yearly_sequence_has_no_year_and_never_resets(): void
    {
        $service = app(IdSequenceService::class);

        $this->assertSame('REF-001', $service->next('ref'));
        Carbon::setTestNow('2027-01-02 09:00:00');
        $this->assertSame('REF-002', $service->next('ref'));
    }

    public function test_unknown_key_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(IdSequenceService::class)->next('nope');
    }
}

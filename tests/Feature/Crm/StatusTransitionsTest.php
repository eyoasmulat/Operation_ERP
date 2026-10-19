<?php

namespace Tests\Feature\Crm;

use App\Services\StatusTransitions;
use Database\Seeders\CrmSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StatusTransitionsTest extends TestCase
{
    use RefreshDatabase;

    private StatusTransitions $statuses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CrmSeeder::class);
        $this->statuses = app(StatusTransitions::class);
    }

    public function test_initial_status_is_the_first_configured_one(): void
    {
        $this->assertSame('new', $this->statuses->initial('lead'));
        $this->assertSame('active', $this->statuses->initial('customer'));
    }

    public function test_configured_transition_is_allowed(): void
    {
        $this->assertTrue($this->statuses->can('lead', 'new', 'contacted'));
    }

    public function test_unconfigured_transition_is_rejected(): void
    {
        $this->assertFalse($this->statuses->can('lead', 'new', 'converted'));
        $this->assertFalse($this->statuses->can('lead', 'converted', 'new'));
    }

    public function test_assert_allowed_throws_a_validation_error_for_a_blocked_move(): void
    {
        $this->expectException(ValidationException::class);

        $this->statuses->assertAllowed('lead', 'new', 'converted');
    }

    public function test_assert_allowed_rejects_unknown_and_unchanged_statuses(): void
    {
        foreach (['nope', 'new'] as $target) {
            try {
                $this->statuses->assertAllowed('lead', 'new', $target);
                $this->fail("Expected a validation error for [{$target}].");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }
        }
    }

    public function test_assert_allowed_passes_for_a_valid_move(): void
    {
        $this->statuses->assertAllowed('lead', 'contacted', 'qualified');

        $this->assertTrue(true);
    }

    public function test_allowed_from_lists_next_statuses_in_order(): void
    {
        $keys = $this->statuses->allowedFrom('lead', 'contacted')->pluck('key')->all();

        $this->assertSame(['qualified', 'unqualified'], $keys);
    }

    public function test_converted_is_a_dead_end(): void
    {
        $this->assertCount(0, $this->statuses->allowedFrom('lead', 'converted'));
    }
}

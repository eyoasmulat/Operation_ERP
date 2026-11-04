<?php

namespace Tests\Feature\Crm;

use App\Models\Opportunity;
use App\Models\OpportunityStageHistory;
use App\Models\PipelineStage;
use App\Services\Crm\OpportunityPipelineService;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class OpportunityPipelineServiceTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_a_failed_history_write_rolls_back_the_stage_and_loss_reason(): void
    {
        $user = $this->crmUser();
        $opportunity = Opportunity::factory()->create([
            'owner_id' => $user->id,
            'pipeline_stage_id' => $this->stage('qualification')->id,
        ]);
        $lost = $this->stage('lost');

        OpportunityStageHistory::creating(function (): never {
            throw new RuntimeException('history write failed');
        });

        try {
            app(OpportunityPipelineService::class)->transition(
                $opportunity,
                $lost->id,
                $user,
                null,
                'Price',
            );
            $this->fail('Expected the history write to abort the transition.');
        } catch (RuntimeException $exception) {
            $this->assertSame('history write failed', $exception->getMessage());
        }

        $opportunity->refresh();
        $this->assertSame($this->stage('qualification')->id, $opportunity->pipeline_stage_id);
        $this->assertNull($opportunity->lost_reason);
        $this->assertNull($opportunity->lost_at);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_reopening_a_lost_opportunity_clears_the_loss_reason(): void
    {
        $user = $this->crmUser();
        $lost = $this->stage('lost');
        $qualification = $this->stage('qualification');
        $opportunity = Opportunity::factory()->create([
            'owner_id' => $user->id,
            'pipeline_stage_id' => $lost->id,
            'lost_reason' => 'Budget withdrawn',
            'lost_at' => now(),
        ]);

        $updated = app(OpportunityPipelineService::class)->transition(
            $opportunity,
            $qualification->id,
            $user,
        );

        $this->assertSame($qualification->id, $updated->pipeline_stage_id);
        $this->assertNull($updated->lost_reason);
        $this->assertNull($updated->lost_at);
        $this->assertDatabaseHas('opportunity_stage_histories', [
            'opportunity_id' => $opportunity->id,
            'from_stage_id' => $lost->id,
            'to_stage_id' => $qualification->id,
        ]);
    }

    public function test_an_already_current_stage_is_rejected_without_a_history_row(): void
    {
        $user = $this->crmUser();
        $qualification = $this->stage('qualification');
        $opportunity = Opportunity::factory()->create([
            'owner_id' => $user->id,
            'pipeline_stage_id' => $qualification->id,
        ]);

        try {
            app(OpportunityPipelineService::class)->transition($opportunity, $qualification->id, $user);
            $this->fail('Expected a validation error for a no-op transition.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'The opportunity is already in that stage.',
                $exception->errors()['pipeline_stage_id'][0],
            );
        }

        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    private function stage(string $slug): PipelineStage
    {
        return PipelineStage::query()->where('slug', $slug)->firstOrFail();
    }
}

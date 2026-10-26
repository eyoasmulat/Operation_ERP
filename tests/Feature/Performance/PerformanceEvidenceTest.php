<?php

namespace Tests\Feature\Performance;

use App\Models\EmployeeTrainingRecord;
use App\Models\PerformanceEvidence;
use App\Models\User;
use App\Services\Performance\EvidenceCollector;
use App\Services\Performance\EvidenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceEvidenceTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function training(int $employeeId, ?string $completedOn, string $title = 'Course'): EmployeeTrainingRecord
    {
        return EmployeeTrainingRecord::query()->create(['employee_profile_id' => $employeeId, 'kind' => 'training', 'title' => $title, 'completed_on' => $completedOn]);
    }

    public function test_only_completed_work_inside_the_period_is_offered_and_attachable(): void
    {
        $employee = $this->profile();
        $reviewer = $this->reviewer();
        $review = $this->newReview($employee, $reviewer);
        $inside = $this->training($employee->id, '2026-06-01', 'Inside');
        $this->training($employee->id, '2025-06-01', 'Before the period');
        $this->training($employee->id, null, 'Not completed');

        $titles = app(EvidenceCollector::class)->candidates($review, $reviewer)->pluck('title')->all();
        $this->assertSame(['Inside'], $titles);

        app(EvidenceService::class)->attach($review, 'training_record', $inside->id, 'Relevant', null, $reviewer);
        $this->assertSame(1, PerformanceEvidence::query()->count());

        $this->expectException(ValidationException::class);
        app(EvidenceService::class)->attach($review, 'training_record', $this->training($employee->id, null)->id, null, null, $reviewer);
    }

    public function test_work_of_another_employee_can_not_be_attached(): void
    {
        $employee = $this->profile();
        $stranger = $this->profile();
        $reviewer = $this->reviewer();
        $review = $this->newReview($employee, $reviewer);
        $foreign = $this->training($stranger->id, '2026-06-01');

        $this->expectException(ValidationException::class);
        app(EvidenceService::class)->attach($review, 'training_record', $foreign->id, null, null, $reviewer);
    }

    public function test_the_snapshot_survives_later_edits_of_the_work(): void
    {
        $employee = $this->profile();
        $reviewer = $this->reviewer();
        $review = $this->newReview($employee, $reviewer);
        $record = $this->training($employee->id, '2026-06-01', 'Original title');

        $evidence = app(EvidenceService::class)->attach($review, 'training_record', $record->id, null, null, $reviewer);
        $record->update(['title' => 'Edited later']);

        $this->assertSame('Original title', $evidence->refresh()->snapshot['title']);
    }

    public function test_evidence_is_locked_once_the_review_leaves_the_working_stages(): void
    {
        $employee = $this->profile();
        $reviewer = $this->reviewer();
        $review = $this->newReview($employee, $reviewer, 'released');
        $record = $this->training($employee->id, '2026-06-01');

        $this->assertFalse($reviewer->can('manageEvidence', $review));
        $this->expectException(\DomainException::class);
        app(EvidenceService::class)->attach($review, 'training_record', $record->id, null, null, $reviewer);
    }

    public function test_the_candidates_endpoint_returns_context_and_no_rating_or_score(): void
    {
        $employee = $this->profile();
        $reviewer = $this->reviewer();
        $review = $this->newReview($employee, $reviewer);
        $this->training($employee->id, '2026-06-01');

        $response = $this->actingAs($reviewer)->getJson(route('performance.evidence.candidates', $review))->assertOk();

        $this->assertStringContainsString('never decide a rating', $response->json('notice'));
        $encoded = strtolower(json_encode($response->json('candidates')));
        foreach (['"rating"', '"score"', 'suggested', '"rank'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        $this->actingAs(User::factory()->create())->getJson(route('performance.evidence.candidates', $review))->assertForbidden();
    }

    public function test_nothing_in_the_evidence_or_report_code_produces_a_rating_or_a_score(): void
    {
        foreach (['EvidenceCollector.php', 'EvidenceService.php', 'PerformanceReportService.php'] as $file) {
            $source = file_get_contents(app_path("Services/Performance/{$file}"));

            $this->assertSame(0, preg_match('/[\'"](rating|score|suggested_[a-z_]+|rank|overall_rating)[\'"]\s*=>/', $source), "{$file} must not emit a rating-like field.");
        }

        foreach ((new Finder)->files()->in(app_path('Services/Performance'))->name('*.php') as $file) {
            $this->assertSame(0, preg_match('/function\s+(suggest|autoRate|computeRating|calculateRating)\w*\(/i', $file->getContents()), "{$file->getFilename()} must not compute a rating.");
        }
    }
}

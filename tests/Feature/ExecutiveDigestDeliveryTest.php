<?php

namespace Tests\Feature;

use App\Jobs\ExecutiveDigest\SendExecutiveDigestDeliveryJob;
use App\Mail\ExecutiveDigestMail;
use App\Models\ExecutiveDigestDelivery;
use App\Models\ExecutiveDigestRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ExecutiveDigestDeliveryTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_delivery_sends_once_and_escapes_dynamic_html(): void
    {
        Mail::fake();
        $recipient = $this->userWithPermissions(['executive_digest.receive']);
        $run = ExecutiveDigestRun::query()->create([
            'report_date' => '2026-12-02',
            'status' => ExecutiveDigestRun::STATUS_READY,
            'snapshot' => [
                'report_date' => '2026-12-02',
                'timezone' => 'Africa/Addis_Ababa',
                'currency' => 'ETB',
                'sections' => [
                    'finance' => [
                        'cash_in' => 0,
                        'cash_out' => 0,
                        'overdue_ar' => 0,
                        'overdue_ap' => 0,
                        'budget_threshold_percent' => 80,
                        'cost_centers_near_budget' => [[
                            'name' => '<script>alert("xss")</script>',
                            'utilization_percent' => 90,
                        ]],
                    ],
                ],
            ],
        ]);
        $delivery = ExecutiveDigestDelivery::query()->create([
            'executive_digest_run_id' => $run->id,
            'user_id' => $recipient->id,
            'email' => $recipient->email,
            'status' => ExecutiveDigestDelivery::STATUS_QUEUED,
        ]);

        $job = new SendExecutiveDigestDeliveryJob($delivery->id);
        $job->handle();
        $job->handle();

        $this->assertSame(ExecutiveDigestDelivery::STATUS_SENT, $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
        Mail::assertSent(ExecutiveDigestMail::class, function (ExecutiveDigestMail $mail) use ($recipient): bool {
            $html = $mail->render();

            $this->assertStringContainsString('&lt;script&gt;', $html);
            $this->assertStringNotContainsString('<script>alert("xss")</script>', $html);

            return $mail->hasTo($recipient->email);
        });
        Mail::assertSentCount(1);
    }
}

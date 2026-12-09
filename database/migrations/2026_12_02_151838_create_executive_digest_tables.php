<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('executive_digest_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary()->default(1);
            $table->boolean('enabled')->default(false);
            $table->time('send_at')->default('08:00:00');
            $table->json('sections');
            $table->json('thresholds');
            $table->json('recipient_role_ids');
            $table->json('recipient_user_ids');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('executive_digest_runs', function (Blueprint $table): void {
            $table->id();
            $table->date('report_date')->unique();
            $table->string('timezone', 64)->nullable();
            $table->string('status', 24)->default('queued');
            $table->json('snapshot')->nullable();
            $table->timestamp('snapshot_generated_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('executive_digest_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('executive_digest_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('status', 24)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['executive_digest_run_id', 'email'], 'executive_digest_deliveries_run_email_unique');
            $table->index(['status', 'claimed_at'], 'executive_digest_deliveries_claim_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('executive_digest_deliveries');
        Schema::dropIfExists('executive_digest_runs');
        Schema::dropIfExists('executive_digest_settings');
    }
};

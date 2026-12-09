<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_messaging_channels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 24);
            $table->string('external_id', 120)->nullable();
            $table->string('display_handle', 120)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('daily_briefing_enabled')->default(true);
            $table->string('link_token_hash', 64)->nullable()->index();
            $table->timestamp('link_token_expires_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'channel'], 'umc_user_channel_unique');
            $table->index(['channel', 'external_id'], 'umc_channel_external_idx');
        });

        Schema::create('employee_morning_briefing_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->date('report_date');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 24);
            $table->string('external_id', 120)->nullable();
            $table->string('status', 24)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('provider_message_id', 128)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['report_date', 'user_id', 'channel'], 'embd_date_user_channel_unique');
            $table->index(['status', 'claimed_at'], 'embd_status_claimed_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_morning_briefing_deliveries');
        Schema::dropIfExists('user_messaging_channels');
    }
};

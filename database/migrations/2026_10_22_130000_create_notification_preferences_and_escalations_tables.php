<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event_key');
            $table->string('channel', 32);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'event_key', 'channel']);
        });

        Schema::create('notification_escalation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('event_key');
            $table->string('severity')->default('high');
            $table->unsignedInteger('delay_hours');
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('recipient_type', 32); // role | user
            $table->unsignedBigInteger('recipient_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['event_key', 'is_active']);
        });

        Schema::create('notification_dispatches', function (Blueprint $table) {
            $table->id();
            $table->string('event_key');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('dedupe_key');
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->timestamp('dispatched_at');
            $table->timestamps();

            $table->unique(['dedupe_key']);
            $table->index(['event_key', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_dispatches');
        Schema::dropIfExists('notification_escalation_rules');
        Schema::dropIfExists('notification_preferences');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->boolean('is_recurring')->default(false)->after('status');
            $table->string('recurrence_pattern', 30)->nullable()->after('is_recurring');
            $table->unsignedSmallInteger('recurrence_interval')->default(1)->after('recurrence_pattern');
            $table->json('recurrence_days_of_week')->nullable()->after('recurrence_interval');
            $table->date('recurrence_ends_at')->nullable()->after('recurrence_days_of_week');
            $table->date('next_recurrence_date')->nullable()->after('recurrence_ends_at');
            $table->timestamp('last_recurrence_at')->nullable()->after('next_recurrence_date');
            $table->foreignId('recurrence_parent_id')->nullable()->after('last_recurrence_at')->constrained('tasks')->nullOnDelete();

            $table->index(['is_recurring', 'next_recurrence_date']);
            $table->index('recurrence_parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['recurrence_parent_id']);
            $table->dropIndex(['is_recurring', 'next_recurrence_date']);
            $table->dropIndex(['recurrence_parent_id']);
            $table->dropColumn([
                'is_recurring',
                'recurrence_pattern',
                'recurrence_interval',
                'recurrence_days_of_week',
                'recurrence_ends_at',
                'next_recurrence_date',
                'last_recurrence_at',
                'recurrence_parent_id',
            ]);
        });
    }
};

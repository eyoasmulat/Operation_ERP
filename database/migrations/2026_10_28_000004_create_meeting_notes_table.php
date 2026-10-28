<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->string('title')->nullable();
            $table->text('body');
            $table->timestamps();

            $table->index(['meeting_id', 'created_at']);
            $table->index('author_user_id');
        });

        // Notes that were typed into the old single "notes" field become the first note of their meeting.
        $now = now();

        DB::table('meetings')
            ->whereNotNull('notes')
            ->where('notes', '!=', '')
            ->orderBy('id')
            ->each(function ($meeting) use ($now): void {
                DB::table('meeting_notes')->insert([
                    'meeting_id' => $meeting->id,
                    'author_user_id' => $meeting->created_by ?? $meeting->organizer_user_id,
                    'title' => null,
                    'body' => $meeting->notes,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_notes');
    }
};

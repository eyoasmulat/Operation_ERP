<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_agenda_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->string('topic');
            $table->text('decision')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['meeting_id', 'sort_order']);
        });

        // Carry over free-text agenda / decisions into per-topic rows.
        DB::table('meetings')->orderBy('id')->chunkById(100, function ($meetings): void {
            foreach ($meetings as $meeting) {
                $topics = preg_split("/\r\n|\n|\r/", (string) ($meeting->agenda ?? '')) ?: [];
                $topics = array_values(array_filter(array_map('trim', $topics), fn (string $line): bool => $line !== ''));
                $decisionBlob = trim((string) ($meeting->decisions ?? ''));

                if ($topics === [] && $decisionBlob === '') {
                    continue;
                }

                if ($topics === []) {
                    $topics = ['Outcomes'];
                }

                $rows = [];
                foreach ($topics as $index => $topic) {
                    $decision = null;
                    if ($decisionBlob !== '' && count($topics) === 1) {
                        $decision = $decisionBlob;
                    } elseif ($decisionBlob !== '' && $index === count($topics) - 1) {
                        $decision = $decisionBlob;
                    }

                    $rows[] = [
                        'meeting_id' => $meeting->id,
                        'topic' => mb_substr($topic, 0, 255),
                        'decision' => $decision,
                        'sort_order' => $index,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                DB::table('meeting_agenda_items')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_agenda_items');
    }
};

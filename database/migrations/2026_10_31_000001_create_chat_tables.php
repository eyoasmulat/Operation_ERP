<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A conversation is either a direct chat between two people (type = direct)
        // or the channel of exactly one organizational unit or one project (type = channel).
        // Channel membership is NOT copied here: it follows unit membership and project
        // membership, so removing someone from a project removes their access automatically.
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20); // direct | channel
            $table->string('name', 120)->nullable();
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->string('direct_key', 64)->nullable()->unique(); // "smallerUserId:largerUserId"
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            // One channel per unit and per project (NULLs do not collide).
            $table->unique('organizational_unit_id');
            $table->unique('project_id');
            $table->index(['type', 'last_message_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE conversations ADD CONSTRAINT conversations_shape_check CHECK (
                    (type = 'direct' AND direct_key IS NOT NULL
                        AND organizational_unit_id IS NULL AND project_id IS NULL)
                    OR
                    (type = 'channel' AND direct_key IS NULL
                        AND ((organizational_unit_id IS NOT NULL) <> (project_id IS NOT NULL)))
                )
            SQL);
        }

        // History is kept: deleting a message only soft-deletes it, and conversations are archived, not removed.
        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('parent_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
            $table->index('parent_message_id');
        });

        // Explicit members of direct chats, plus every user's read position (for unread counts),
        // including in channels (created the first time someone opens the channel).
        Schema::create('conversation_participants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('last_read_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('muted_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('message_mentions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['message_id', 'user_id']);
            $table->index('user_id');
        });

        // Links to tasks, tickets, projects, documents... Polymorphic on purpose: no foreign key to those
        // tables, and every link is checked against that record's own visibility when it is shown.
        Schema::create('message_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->morphs('linkable');
            $table->timestamp('created_at')->nullable();

            $table->unique(['message_id', 'linkable_type', 'linkable_id']);
        });

        // Files live on a private disk and are only served through a controller that checks access.
        Schema::create('message_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('disk', 40)->default('local');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();

            $table->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('message_links');
        Schema::dropIfExists('message_mentions');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};

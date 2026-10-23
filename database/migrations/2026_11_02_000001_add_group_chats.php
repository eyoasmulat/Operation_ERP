<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A person added to a group later only sees messages with an id above this number.
        Schema::table('conversation_participants', function (Blueprint $table): void {
            $table->unsignedBigInteger('visible_from_message_id')->default(0)->after('last_read_message_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE conversations DROP CONSTRAINT IF EXISTS conversations_shape_check');
            DB::statement(<<<'SQL'
                ALTER TABLE conversations ADD CONSTRAINT conversations_shape_check CHECK (
                    (type = 'direct' AND direct_key IS NOT NULL
                        AND organizational_unit_id IS NULL AND project_id IS NULL)
                    OR
                    (type = 'group' AND direct_key IS NULL AND name IS NOT NULL
                        AND organizational_unit_id IS NULL AND project_id IS NULL)
                    OR
                    (type = 'channel' AND direct_key IS NULL
                        AND ((organizational_unit_id IS NOT NULL) <> (project_id IS NOT NULL)))
                )
            SQL);
        }
    }

    public function down(): void
    {
        // Rolling back fails loudly if group conversations exist: history is never deleted silently.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE conversations DROP CONSTRAINT IF EXISTS conversations_shape_check');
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

        Schema::table('conversation_participants', function (Blueprint $table): void {
            $table->dropColumn('visible_from_message_id');
        });
    }
};

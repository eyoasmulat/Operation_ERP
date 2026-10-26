<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * There is one audit log. Copies existing CRM audit rows into activity_log, then drops the CRM-only table.
 * Runs after add_audit_columns_to_activity_log_table (needs ip_address).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_audit_logs')) {
            return;
        }

        $userType = (new User)->getMorphClass();

        DB::table('crm_audit_logs')->orderBy('id')->chunkById(500, function ($rows) use ($userType): void {
            $insert = [];

            foreach ($rows as $row) {
                $module = Str::snake(class_basename((string) $row->auditable_type));

                $insert[] = [
                    'log_name' => $module,
                    'description' => Str::headline($row->action),
                    'event' => $module.'.'.$row->action,
                    'subject_type' => $row->auditable_type,
                    'subject_id' => $row->auditable_id,
                    'causer_type' => $row->user_id === null ? null : $userType,
                    'causer_id' => $row->user_id,
                    'attribute_changes' => $row->properties === null ? null : json_encode(['attributes' => json_decode($row->properties, true)]),
                    'properties' => json_encode([]),
                    'ip_address' => $row->ip_address,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->created_at,
                ];
            }

            DB::table('activity_log')->insert($insert);
        });

        Schema::drop('crm_audit_logs');
    }

    public function down(): void
    {
        Schema::create('crm_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            $table->string('action', 64);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['auditable_type', 'auditable_id']);
        });
    }
};

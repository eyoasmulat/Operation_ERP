<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_import_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_number', 40)->unique();
            $table->string('original_filename', 255);
            $table->string('file_path', 500);
            $table->string('status', 24)->default('previewed');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_rows')->default(0);
            $table->json('payload_json')->nullable();
            $table->string('error_report_path', 500)->nullable();
            $table->string('skipped_report_path', 500)->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status'], 'lead_import_batches_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_import_batches');
    }
};

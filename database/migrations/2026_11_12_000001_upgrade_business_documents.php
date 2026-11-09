<?php

use App\Services\Documents\DocumentNumbering;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns the flat business_documents list into a controlled document register: numbers, versions, department,
 * review and approval, expiry/review dates, confidentiality and links to projects, tasks, tickets and employees.
 * Every step checks what exists, so it is safe to re-run after a partial run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('document_types', 'code')) {
            Schema::table('document_types', function (Blueprint $table): void {
                $table->string('code', 10)->nullable()->after('slug');
            });
        }

        Schema::table('business_documents', function (Blueprint $table): void {
            if (! Schema::hasColumn('business_documents', 'document_number')) {
                $table->string('document_number', 80)->nullable()->unique()->after('id');
                $table->date('document_date')->nullable()->after('document_number');
                $table->foreignId('organizational_unit_id')->nullable()->after('owner_id')->constrained('organizational_units')->nullOnDelete();
                $table->string('status', 30)->default('draft')->after('category');
                $table->string('confidentiality', 20)->default('internal')->after('status');
                $table->foreignId('reviewer_user_id')->nullable()->after('confidentiality')->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
                $table->date('expires_on')->nullable();
                $table->date('review_due_on')->nullable();
                $table->unsignedInteger('current_version')->default(1);
                $table->string('checksum', 64)->nullable();

                $table->index('status');
                $table->index('expires_on');
                $table->index('review_due_on');
                $table->index('organizational_unit_id');
                $table->index('reviewer_user_id');
            }
        });

        if (! Schema::hasTable('business_document_versions')) {
            Schema::create('business_document_versions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('business_document_id')->constrained('business_documents')->cascadeOnDelete();
                $table->unsignedInteger('version_number');
                $table->string('path');
                $table->string('original_name');
                $table->string('mime_type')->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->string('checksum', 64)->nullable();
                $table->text('change_note')->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['business_document_id', 'version_number'], 'bdv_doc_version_unique');
            });
        }

        if (! Schema::hasTable('business_document_links')) {
            Schema::create('business_document_links', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('business_document_id')->constrained('business_documents')->cascadeOnDelete();
                $table->string('linkable_type', 30); // alias from config('documents.linkable')
                $table->unsignedBigInteger('linkable_id');
                $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['business_document_id', 'linkable_type', 'linkable_id'], 'bdoc_links_unique');
                $table->index(['linkable_type', 'linkable_id']);
            });
        }

        if (! Schema::hasTable('document_sequences')) {
            Schema::create('document_sequences', function (Blueprint $table): void {
                $table->id();
                $table->string('type_code', 20);
                $table->string('period', 10); // 2026-10, 2026 or "all"
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();

                $table->unique(['type_code', 'period']);
            });
        }

        $this->seedStatuses();
        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('business_document_links');
        Schema::dropIfExists('business_document_versions');

        DB::table('status_transitions')->where('type', 'document')->delete();
        DB::table('statuses')->where('type', 'document')->delete();

        Schema::table('business_documents', function (Blueprint $table): void {
            foreach (['organizational_unit_id', 'reviewer_user_id', 'decided_by'] as $fk) {
                $table->dropConstrainedForeignId($fk);
            }

            $table->dropColumn(['document_number', 'document_date', 'status', 'confidentiality', 'submitted_at', 'decided_at', 'decision_note', 'expires_on', 'review_due_on', 'current_version', 'checksum']);
        });

        Schema::table('document_types', function (Blueprint $table): void {
            $table->dropColumn('code');
        });
    }

    private function seedStatuses(): void
    {
        $now = now();
        $statuses = ['draft' => 'Draft', 'in_review' => 'In Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];
        $order = 0;
        $rows = [];

        foreach ($statuses as $key => $label) {
            $rows[] = ['type' => 'document', 'key' => $key, 'label' => $label, 'sort_order' => $order++, 'created_at' => $now, 'updated_at' => $now];
        }

        DB::table('statuses')->upsert($rows, ['type', 'key'], ['label', 'sort_order', 'updated_at']);

        // Approving or rejecting needs documents.approve; the reviewer named on the document does it, or anyone holding it.
        $transitions = [
            ['draft', 'in_review', ['reviewer_user_id'], null],
            ['in_review', 'draft', [], null],
            ['in_review', 'approved', [], 'documents.approve'],
            ['in_review', 'rejected', [], 'documents.approve'],
            ['rejected', 'draft', [], null],
            ['approved', 'draft', [], 'documents.approve'],
        ];

        DB::table('status_transitions')->upsert(
            array_map(fn (array $t) => [
                'type' => 'document',
                'from_key' => $t[0],
                'to_key' => $t[1],
                'required_fields' => json_encode($t[2]),
                'required_permission' => $t[3],
                'created_at' => $now,
                'updated_at' => $now,
            ], $transitions),
            ['type', 'from_key', 'to_key'],
            ['required_fields', 'required_permission', 'updated_at'],
        );
    }

    /** Type codes, a version 1 row for every existing file, and a number for every existing document. */
    private function backfill(): void
    {
        foreach (DB::table('document_types')->whereNull('code')->get(['id', 'slug', 'name']) as $type) {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $type->slug) ?: 'DOC');
            DB::table('document_types')->where('id', $type->id)->update(['code' => substr($code, 0, 4)]);
        }

        $numbering = app(DocumentNumbering::class);

        DB::table('business_documents')->whereNull('document_number')->orderBy('id')->each(function ($doc) use ($numbering): void {
            $date = Carbon::parse($doc->created_at ?? now());

            DB::table('business_documents')->where('id', $doc->id)->update([
                'document_number' => $numbering->issue((string) $doc->document_type, $date),
                'document_date' => $date->toDateString(),
            ]);

            if (! DB::table('business_document_versions')->where('business_document_id', $doc->id)->exists()) {
                DB::table('business_document_versions')->insert([
                    'business_document_id' => $doc->id,
                    'version_number' => 1,
                    'path' => $doc->path,
                    'original_name' => $doc->original_name,
                    'mime_type' => $doc->mime_type,
                    'size' => $doc->size,
                    'uploaded_by' => $doc->uploaded_by,
                    'created_at' => $doc->created_at,
                    'updated_at' => $doc->updated_at,
                ]);
            }
        });
    }
};

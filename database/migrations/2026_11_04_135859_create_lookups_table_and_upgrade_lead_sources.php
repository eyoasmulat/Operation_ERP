<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lookups', function (Blueprint $table) {
            $table->id();
            $table->string('type', 64);
            $table->string('code', 64);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('color', 32)->default('slate');
            $table->integer('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_terminal')->default(false);
            $table->boolean('is_converted')->default(false);
            $table->boolean('requires_due_date')->default(false);
            $table->boolean('requires_start_end')->default(false);
            $table->boolean('counts_as_lead_response')->default(false);
            $table->timestamps();

            $table->unique(['type', 'code']);
            $table->index('type');
        });

        Schema::table('lead_sources', function (Blueprint $table) {
            if (! Schema::hasColumn('lead_sources', 'code')) {
                $table->string('code', 64)->nullable()->after('id');
            }
            if (! Schema::hasColumn('lead_sources', 'description')) {
                $table->text('description')->nullable()->after('name');
            }
            if (! Schema::hasColumn('lead_sources', 'color')) {
                $table->string('color', 32)->default('blue')->after('description');
            }
            if (! Schema::hasColumn('lead_sources', 'position')) {
                $table->integer('position')->default(0)->after('color');
            }
        });

        // Populate lead_sources code for existing rows if needed
        $sources = DB::table('lead_sources')->get();
        foreach ($sources as $index => $source) {
            $code = $source->code ?? Str::slug($source->name, '_');
            DB::table('lead_sources')->where('id', $source->id)->update([
                'code' => $code,
                'position' => $source->position ?: $index,
            ]);
        }

        Schema::table('lead_sources', function (Blueprint $table) {
            $table->unique('code');
        });

        // Add optional foreign keys / lookup bindings
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'organization_type_id')) {
                $table->foreignId('organization_type_id')->nullable()->after('industry')->constrained('lookups')->nullOnDelete();
            }
            if (! Schema::hasColumn('organizations', 'industry_id')) {
                $table->foreignId('industry_id')->nullable()->after('organization_type_id')->constrained('lookups')->nullOnDelete();
            }
        });

        Schema::table('opportunities', function (Blueprint $table) {
            if (! Schema::hasColumn('opportunities', 'closed_lost_reason_id')) {
                $table->foreignId('closed_lost_reason_id')->nullable()->after('lost_reason')->constrained('lookups')->nullOnDelete();
            }
        });

        Schema::table('customer_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('customer_documents', 'document_category_id')) {
                $table->foreignId('document_category_id')->nullable()->after('customer_id')->constrained('lookups')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('customer_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('document_category_id');
        });

        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_lost_reason_id');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('industry_id');
            $table->dropConstrainedForeignId('organization_type_id');
        });

        Schema::table('lead_sources', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'description', 'color', 'position']);
        });

        Schema::dropIfExists('lookups');
    }
};

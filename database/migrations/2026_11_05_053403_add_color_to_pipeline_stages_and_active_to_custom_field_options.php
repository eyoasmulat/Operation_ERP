<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pipeline_stages') && ! Schema::hasColumn('pipeline_stages', 'color')) {
            Schema::table('pipeline_stages', function (Blueprint $table) {
                $table->string('color', 32)->default('slate')->after('sort_order');
            });

            // Backfill standard color rotation for existing pipeline stages
            $rotation = ['blue', 'indigo', 'purple', 'amber', 'emerald', 'rose'];
            $stages = DB::table('pipeline_stages')->orderBy('sort_order')->orderBy('id')->get(['id', 'is_won', 'is_lost']);
            foreach ($stages as $index => $stage) {
                if ($stage->is_won) {
                    $color = 'emerald';
                } elseif ($stage->is_lost) {
                    $color = 'rose';
                } else {
                    $color = $rotation[$index % count($rotation)];
                }

                DB::table('pipeline_stages')->where('id', $stage->id)->update(['color' => $color]);
            }
        }

        if (Schema::hasTable('custom_field_options') && ! Schema::hasColumn('custom_field_options', 'is_active')) {
            Schema::table('custom_field_options', function (Blueprint $table) {
                $table->boolean('is_active')->default(true)->after('sort_order');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pipeline_stages') && Schema::hasColumn('pipeline_stages', 'color')) {
            Schema::table('pipeline_stages', function (Blueprint $table) {
                $table->dropColumn('color');
            });
        }

        if (Schema::hasTable('custom_field_options') && Schema::hasColumn('custom_field_options', 'is_active')) {
            Schema::table('custom_field_options', function (Blueprint $table) {
                $table->dropColumn('is_active');
            });
        }
    }
};

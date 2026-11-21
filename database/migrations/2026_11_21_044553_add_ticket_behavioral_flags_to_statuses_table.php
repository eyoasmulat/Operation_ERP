<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statuses', function (Blueprint $table): void {
            $table->boolean('is_resolved')->default(false)->after('is_closed');
            $table->boolean('pauses_sla')->default(false)->after('is_resolved');
            $table->boolean('is_blocked')->default(false)->after('pauses_sla');
            $table->boolean('is_reopen_target')->default(false)->after('is_blocked');
        });

        $resolvedKeys = (array) config('tickets.statuses.resolved', ['resolved']);
        // Exclude closed keys from is_resolved unless explicitly 'resolved'
        $closedKeys = (array) config('tickets.statuses.closed', ['closed', 'cancelled']);
        $pureResolvedKeys = array_values(array_diff($resolvedKeys, $closedKeys));
        if ($pureResolvedKeys === []) {
            $pureResolvedKeys = ['resolved'];
        }

        $slaPausingKeys = (array) config('tickets.statuses.sla_pausing', ['waiting_customer']);

        DB::table('statuses')
            ->where('type', 'ticket')
            ->whereIn('key', $pureResolvedKeys)
            ->update(['is_resolved' => true]);

        DB::table('statuses')
            ->where('type', 'ticket')
            ->whereIn('key', $slaPausingKeys)
            ->update(['pauses_sla' => true]);

        DB::table('statuses')
            ->where('type', 'ticket')
            ->where('key', 'blocked')
            ->update(['is_blocked' => true]);

        DB::table('statuses')
            ->where('type', 'ticket')
            ->where('key', 'reopened')
            ->update(['is_reopen_target' => true]);
    }

    public function down(): void
    {
        Schema::table('statuses', function (Blueprint $table): void {
            $table->dropColumn([
                'is_resolved',
                'pauses_sla',
                'is_blocked',
                'is_reopen_target',
            ]);
        });
    }
};

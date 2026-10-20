<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;


return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->where(fn ($query) => $query->whereNull('invited_at')->orWhereNotNull('invitation_accepted_at'))
            ->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        // Verification state cannot be restored to what it was; nothing to undo.
    }
};

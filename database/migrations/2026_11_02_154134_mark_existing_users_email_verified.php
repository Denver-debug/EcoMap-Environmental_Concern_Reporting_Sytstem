<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Accounts created before email verification existed keep working:
     * residents who already report and join challenges are not suddenly
     * blocked. Only accounts registered from now on must confirm their
     * address.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    /**
     * Nothing to undo: grandfathered accounts cannot be told apart from
     * accounts that verified normally.
     */
    public function down(): void
    {
        //
    }
};

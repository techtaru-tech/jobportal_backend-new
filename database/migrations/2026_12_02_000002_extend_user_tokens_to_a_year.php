<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Sign-ins now last a year (options.token_ttl_days). Tokens already issued
 * for 30 days get the same year, counted from when they were issued — so
 * nobody signed in today is logged out at the old 30-day mark. Admin
 * tokens are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('personal_access_tokens')
            ->where('tokenable_type', 'like', '%User')
            ->whereNotNull('expires_at')
            ->orderBy('id')
            ->each(function ($token) {
                $yearOn = \Illuminate\Support\Carbon::parse($token->created_at)->addDays(365);
                if ($yearOn->gt(\Illuminate\Support\Carbon::parse($token->expires_at))) {
                    DB::table('personal_access_tokens')->where('id', $token->id)->update(['expires_at' => $yearOn]);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: a longer sign-in is not shortened again.
    }
};

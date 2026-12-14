<?php

use App\Support\PolicyPages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the Refund and Cancellation policy pages (the payment gateway checks
 * the website for both). insertOrIgnore: a page the admin already wrote is
 * left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (PolicyPages::all() as $slug => $page) {
            DB::table('content_pages')->insertOrIgnore([
                'slug' => $slug,
                'title' => $page['title'],
                'body' => $page['body'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('content_pages')->whereIn('slug', array_keys(PolicyPages::all()))->delete();
    }
};

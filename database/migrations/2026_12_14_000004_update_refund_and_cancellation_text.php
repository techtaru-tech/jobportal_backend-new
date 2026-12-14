<?php

use App\Support\PolicyPages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Clearer Refund / Cancellation copy (timelines, refund mode, how to ask,
 * no cancellation charge) for the payment gateway's page check. Only pages
 * nobody has edited since they were added (updated_at = created_at) are
 * replaced; an admin's own text is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (PolicyPages::all() as $slug => $page) {
            DB::table('content_pages')
                ->where('slug', $slug)
                ->whereColumn('updated_at', 'created_at')
                ->update(['title' => $page['title'], 'body' => $page['body'], 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        // The earlier copy is not kept; nothing to undo.
    }
};

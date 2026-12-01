<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Employer plans are per company: a plan bought for one company posts that
 * company's jobs only, so an employer with two companies needs a plan for
 * each. `organisation_id` names the company a credit is for.
 *
 * Null = any of the account's companies: the free job posts (they belong to
 * the account), and plans bought before this change, which keep working
 * for every company until they run out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_credits', function (Blueprint $table) {
            $table->foreignId('organisation_id')->nullable()->after('user_id')
                ->constrained('organisations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('job_credits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organisation_id');
        });
    }
};

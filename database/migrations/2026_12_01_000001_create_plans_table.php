<?php

use App\Services\PlanSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Paid plans as rows, managed in Admin → Plans & pricing: any number per
 * side, each with its own name, price, length and on/off switch.
 *
 * The one plan each side had (its name, price and days in `app_settings`)
 * becomes the first row, under the id it already had — orders, credits and
 * subscriptions that name it keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            // recruiter | jobSeeker
            $table->string('audience', 20);
            // What orders, credits and subscriptions store; never changes.
            $table->string('code', 40)->unique();
            $table->string('name', 40);
            // Includes GST — what the payer is charged.
            $table->unsignedInteger('price_paise');
            $table->unsignedSmallInteger('days');
            // Employer plans: job posts it allows; null = unlimited.
            $table->unsignedInteger('job_posts')->nullable();
            // Job seeker plans: watermark-free resume included.
            $table->boolean('includes_resume')->default(false);
            // Extra lines shown on the plan card.
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_popular')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['audience', 'is_active', 'sort_order']);
        });

        $setting = function (string $name) {
            try {
                return PlanSettings::get($name);
            } catch (\Throwable) {
                return PlanSettings::DEFAULTS[$name];
            }
        };

        DB::table('plans')->insert([
            [
                'audience' => 'recruiter',
                'code' => PlanSettings::RECRUITER_PAID,
                'name' => (string) $setting('recruiter_plan_name'),
                'price_paise' => max(100, (int) $setting('recruiter_price_paise')),
                'days' => max(1, (int) $setting('recruiter_days')),
                'job_posts' => null,
                'includes_resume' => false,
                'features' => null,
                'is_active' => true,
                'is_popular' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'audience' => 'jobSeeker',
                'code' => PlanSettings::SEEKER_PAID,
                'name' => (string) $setting('seeker_plan_name'),
                'price_paise' => max(100, (int) $setting('seeker_price_paise')),
                'days' => max(1, (int) $setting('seeker_days')),
                'job_posts' => null,
                'includes_resume' => (bool) $setting('seeker_includes_resume'),
                'features' => null,
                'is_active' => true,
                'is_popular' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};

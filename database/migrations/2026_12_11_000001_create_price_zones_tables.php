<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * District-wise plan prices (Admin → District prices, App\Services\PlanPricing).
 *
 *  price_zones       a few zones (Metro, Normal, Small city), each a % on
 *                    every plan's price; one is the default.
 *  price_zone_areas  which zone a state (district null) or one district is in.
 *  price_locations   where each buyer was last priced: the district found,
 *                    how sure, the one before (the 90-day rule) and an
 *                    admin's fix. Also the Location check list.
 *
 * Seeded at 0%, so nothing costs anything different until an admin sets it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->smallInteger('percent')->default(0);   // +20 = 20% more, -30 = 30% less
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('price_zone_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_zone_id')->constrained('price_zones')->cascadeOnDelete();
            $table->string('state', 80);
            $table->string('district', 80)->default('');    // '' = the whole state
            $table->timestamps();
            $table->unique(['state', 'district']);
        });

        Schema::create('price_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('audience', 20);
            $table->unsignedBigInteger('organisation_id')->default(0); // 0 = none
            $table->string('state', 80)->nullable();
            $table->string('district', 80)->nullable();
            $table->string('source', 20);                    // list | matched | pincode | job | none | admin
            $table->string('status', 20);                    // ok | unclear | mismatch
            $table->string('note', 191)->nullable();
            $table->string('previous_state', 80)->nullable();
            $table->string('previous_district', 80)->nullable();
            $table->timestamp('changed_at')->nullable();
            $table->boolean('is_override')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'audience', 'organisation_id']);
            $table->index('status');
        });

        $now = now();
        DB::table('price_zones')->insert([
            ['name' => 'Metro', 'percent' => 0, 'is_default' => false, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Normal', 'percent' => 0, 'is_default' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Small city', 'percent' => 0, 'is_default' => false, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $metro = DB::table('price_zones')->where('name', 'Metro')->value('id');
        $metros = [
            ['Delhi', ''], ['Maharashtra', 'Mumbai'], ['Maharashtra', 'Mumbai Suburban'], ['Maharashtra', 'Pune'],
            ['Karnataka', 'Bengaluru'], ['Karnataka', 'Bengaluru Urban'], ['Telangana', 'Hyderabad'],
            ['Tamil Nadu', 'Chennai'], ['West Bengal', 'Kolkata'], ['Gujarat', 'Ahmedabad'],
        ];
        $known = require config_path('india_locations.php');
        foreach ($metros as [$state, $district]) {
            if (! isset($known[$state]) || ($district !== '' && ! in_array($district, $known[$state], true))) {
                continue;
            }
            DB::table('price_zone_areas')->insert([
                'price_zone_id' => $metro, 'state' => $state, 'district' => $district, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('price_locations');
        Schema::dropIfExists('price_zone_areas');
        Schema::dropIfExists('price_zones');
    }
};

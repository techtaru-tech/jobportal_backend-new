<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per OTP sign-in, with where it came from (android / ios / web), so
 * the dashboard can say how many people use each platform, per side.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('platform', 10);
            $table->boolean('is_new_user')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['created_at', 'platform', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_events');
    }
};

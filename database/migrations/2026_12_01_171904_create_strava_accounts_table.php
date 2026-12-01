<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A user's Strava connection. Tokens are stored encrypted; Strava rotates the refresh token on every refresh.
     */
    public function up(): void
    {
        Schema::create('strava_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('athlete_id')->unique();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('username')->nullable();
            $table->string('profile_url')->nullable();
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('expires_at');
            $table->json('scopes')->nullable();
            $table->boolean('auto_post')->default(false);
            $table->string('default_visibility')->nullable(); // null = the athlete's Strava default | followers_only | only_me
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('strava_accounts');
    }
};

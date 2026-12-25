<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('repositories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('github_id')->unique();
            $table->string('name')->unique();
            $table->string('url');
            $table->text('description')->nullable();
            $table->string('language')->nullable();
            $table->string('license')->nullable();
            $table->string('default_branch')->nullable();
            $table->json('topics')->nullable();
            $table->string('avatar_url')->nullable();
            $table->string('homepage')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->unsignedInteger('stars_count')->default(0);
            $table->unsignedInteger('forks_count')->default(0);
            $table->unsignedInteger('issues_count')->default(0);
            $table->unsignedInteger('watchers_count')->default(0);
            $table->timestamp('pushed_at')->nullable();
            $table->timestamp('github_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('repositories');
    }
};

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
        Schema::create('releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('github_id')->unique();
            $table->string('tag_name');
            $table->string('name')->nullable();
            $table->string('url');
            $table->text('body')->nullable();
            $table->string('author_login')->nullable();
            $table->string('author_avatar_url')->nullable();
            $table->boolean('is_prerelease')->default(false);
            $table->boolean('is_draft')->default(false);
            $table->unsignedInteger('assets_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['repository_id', 'published_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('releases');
    }
};

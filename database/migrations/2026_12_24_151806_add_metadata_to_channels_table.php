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
        Schema::table('channels', function (Blueprint $table) {
            $table->string('custom_url')->nullable();
            $table->string('banner_url')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('video_count')->nullable();
            $table->unsignedBigInteger('view_count')->nullable();
            $table->unsignedBigInteger('subscribers_count')->nullable();
            $table->unsignedBigInteger('comment_count')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->dropColumn([
                'custom_url',
                'banner_url',
                'published_at',
                'video_count',
                'view_count',
                'subscribers_count',
                'comment_count',
            ]);
        });
    }
};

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
        Schema::table('videos', function (Blueprint $table) {
            $table->json('tags')->nullable();
            $table->unsignedBigInteger('view_count')->nullable();
            $table->unsignedBigInteger('like_count')->nullable();
            $table->unsignedBigInteger('dislike_count')->nullable();
            $table->unsignedBigInteger('comment_count')->nullable();
            $table->boolean('is_short')->default(false);
            $table->dropColumn('url');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->string('url')->nullable();
            $table->dropColumn([
                'tags',
                'view_count',
                'like_count',
                'dislike_count',
                'comment_count',
                'is_short',
            ]);
        });
    }
};

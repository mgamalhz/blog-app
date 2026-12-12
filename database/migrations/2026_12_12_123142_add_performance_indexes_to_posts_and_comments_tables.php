<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            // 1. Speeds up public published posts listing & sorting
            $table->index(['deleted_at', 'published_at', 'created_at'], 'idx_posts_deleted_published_created');

            // 2. Speeds up filtering published posts by specific author
            $table->index(['author_id', 'published_at'], 'idx_posts_author_published');

            // 3. Speeds up author's trashed & authored posts filtering
            $table->index(['author_id', 'deleted_at'], 'idx_posts_author_deleted');
        });

        Schema::table('comments', function (Blueprint $table) {
            // 4. Speeds up post comments pagination ordered by created_at
            $table->index(['post_id', 'created_at'], 'idx_comments_post_created');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('idx_posts_deleted_published_created');
            $table->dropIndex('idx_posts_author_published');
            $table->dropIndex('idx_posts_author_deleted');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropIndex('idx_comments_post_created');
        });
    }
};

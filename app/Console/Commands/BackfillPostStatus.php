<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillPostStatus extends Command
{
    protected $signature = 'posts:backfill-status {--chunk=500 : Number of rows to process per batch}';

    protected $description = 'Safely backfill the posts.status column in bounded chunks without locking the table';

    public function handle(): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $updatedCount = 0;

        $this->info("Starting idempotent backfill in chunks of {$chunkSize}...");

        // Process soft-deleted rows too so no historical row is left unmigrated
        Post::withTrashed()
            ->whereNull('status')
            ->chunkById($chunkSize, function ($posts) use (&$updatedCount): void {
                foreach ($posts as $post) {
                    $isPublished = (bool) $post->published || ! is_null($post->published_at);
                    $newStatus = $isPublished ? 'published' : 'draft';

                    // Conditional update guarantees we never overwrite a row updated concurrently
                    $affected = DB::table('posts')
                        ->where('id', $post->id)
                        ->whereNull('status')
                        ->update(['status' => $newStatus]);

                    $updatedCount += $affected;
                }
            });

        $this->info("Backfill complete. Migrated {$updatedCount} row(s).");

        return self::SUCCESS;
    }
}

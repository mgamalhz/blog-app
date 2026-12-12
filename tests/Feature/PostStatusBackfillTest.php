<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostStatusBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_dual_write_keeps_status_and_published_in_sync_on_create_and_update(): void
    {
        $draft = Post::factory()->create([
            'published' => false,
            'published_at' => null,
        ]);

        $this->assertSame('draft', $draft->fresh()->status);

        $draft->published_at = now();
        $draft->save();

        $this->assertSame('published', $draft->fresh()->status);
    }

    public function test_chunked_backfill_migrates_legacy_null_status_rows_and_is_idempotent(): void
    {
        $p1 = Post::factory()->create();
        $p2 = Post::factory()->create();
        $alreadyMigrated = Post::factory()->create();

        // Simulate legacy pre-expand rows where `status` is NULL
        DB::table('posts')->where('id', $p1->id)->update(['published' => true, 'published_at' => now(), 'status' => null]);
        DB::table('posts')->where('id', $p2->id)->update(['published' => false, 'published_at' => null, 'status' => null]);
        DB::table('posts')->where('id', $alreadyMigrated->id)->update(['status' => 'archived']);

        // Run backfill in small chunks of 1
        $exitCode = Artisan::call('posts:backfill-status', ['--chunk' => 1]);
        $this->assertSame(0, $exitCode);

        $this->assertSame('published', $p1->fresh()->status);
        $this->assertSame('draft', $p2->fresh()->status);
        // Already-migrated custom status must not be overwritten
        $this->assertSame('archived', $alreadyMigrated->fresh()->status);

        // Re-running backfill must safely process 0 rows (idempotent)
        $secondExitCode = Artisan::call('posts:backfill-status', ['--chunk' => 1]);
        $this->assertSame(0, $secondExitCode);
        $this->assertStringContainsString('Migrated 0 row(s).', Artisan::output());
    }
}

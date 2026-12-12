<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

class BenchmarkEndpoints extends Command
{
    protected $signature = 'app:benchmark {--seed : Seed realistic dataset before benchmarking}';

    protected $description = 'Measure response time, query count, and EXPLAIN plans for the 3 slowest endpoints';

    public function handle(): int
    {
        if ($this->option('seed')) {
            $this->info('Seeding database with realistic dataset...');
            $users = User::factory()->count(10)->create();
            $categories = Category::factory()->count(5)->create();

            // 3,000 published posts
            Post::factory()->count(3000)->recycle($users)->recycle($categories)->create([
                'published' => true,
                'published_at' => now()->subDays(rand(1, 60)),
            ]);

            // 500 soft-deleted posts for user #1
            Post::factory()->count(500)->recycle($categories)->create([
                'author_id' => $users->first()->id,
                'deleted_at' => now(),
            ]);

            $samplePosts = Post::inRandomOrder()->take(200)->get();

            // 6,000 comments across sample posts
            Comment::factory()->count(6000)->recycle($users)->recycle($samplePosts)->create();
            $this->info('Seeding completed.');
        }

        $user = User::first();
        $postWithComments = Comment::select('post_id', DB::raw('count(*) as total'))
            ->groupBy('post_id')
            ->orderByDesc('total')
            ->first()?->post_id ?? Post::first()->id;

        $endpoints = [
            '1. GET /api/posts (List)' => fn () => Request::create('/api/posts?sort=created_at&direction=desc', 'GET'),
            '2. GET /api/posts/trashed' => function () use ($user) {
                Sanctum::actingAs($user);

                return Request::create('/api/posts/trashed', 'GET');
            },
            "3. GET /api/posts/{$postWithComments}/comments" => fn () => Request::create("/api/posts/{$postWithComments}/comments", 'GET'),
        ];

        $this->newLine();
        foreach ($endpoints as $label => $requestFactory) {
            // Warmup once
            app()->handle($requestFactory());

            $runs = 5;
            $totalMs = 0;
            $queryCount = 0;

            for ($i = 0; $i < $runs; $i++) {
                DB::flushQueryLog();
                DB::enableQueryLog();

                $start = hrtime(true);
                $response = app()->handle($requestFactory());
                $elapsedMs = (hrtime(true) - $start) / 1_000_000;

                $totalMs += $elapsedMs;
                $queryCount = count(DB::getQueryLog());
            }

            $avgMs = round($totalMs / $runs, 2);
            $this->line("<info>{$label}</info> => Avg Time: <comment>{$avgMs} ms</comment> | Queries: <comment>{$queryCount}</comment> | Status: {$response->getStatusCode()}");
        }

        $this->newLine();
        $this->info('--- EXPLAIN Plans ---');
        $explain1 = DB::select('EXPLAIN SELECT * FROM posts WHERE (published_at IS NOT NULL AND published_at <= NOW()) AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 15');
        $this->line('Posts Index EXPLAIN: type='.($explain1[0]->type ?? 'N/A').', key='.($explain1[0]->key ?? 'NULL').', rows='.($explain1[0]->rows ?? 'N/A').', Extra='.($explain1[0]->Extra ?? 'N/A'));

        $explain2 = DB::select("EXPLAIN SELECT * FROM posts WHERE author_id = {$user->id} AND deleted_at IS NOT NULL LIMIT 15");
        $this->line('Trashed Posts EXPLAIN: type='.($explain2[0]->type ?? 'N/A').', key='.($explain2[0]->key ?? 'NULL').', rows='.($explain2[0]->rows ?? 'N/A').', Extra='.($explain2[0]->Extra ?? 'N/A'));

        $explain3 = DB::select("EXPLAIN SELECT * FROM comments WHERE post_id = {$postWithComments} ORDER BY created_at DESC LIMIT 10");
        $this->line('Post Comments EXPLAIN: type='.($explain3[0]->type ?? 'N/A').', key='.($explain3[0]->key ?? 'NULL').', rows='.($explain3[0]->rows ?? 'N/A').', Extra='.($explain3[0]->Extra ?? 'N/A'));

        return self::SUCCESS;
    }
}

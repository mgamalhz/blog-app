<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexPostRequest;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * @group Posts
 *
 * Endpoints for listing, creating, updating, and deleting blog posts.
 */
class PostController extends Controller
{
    protected PostService $postService;

    public function __construct(PostService $postService)
    {
        $this->postService = $postService;
    }

    /**
     * List posts
     *
     * Returns a paginated list of published posts (plus drafts belonging to the authenticated author).
     * Supports filtering by 'search', 'category_id', and 'author_id', as well as sorting.
     *
     * @unauthenticated
     *
     * @response 200 scenario="Success" {
     *   "data": [
     *     {
     *       "id": 1,
     *       "title": "Getting Started with Laravel",
     *       "body": "Detailed content of the post...",
     *       "published": true,
     *       "published_at": "2026-12-07T01:00:00.000000Z",
     *       "created_at": "2026-12-07T01:00:00.000000Z",
     *       "author": {
     *         "id": 1,
     *         "name": "Ahmed"
     *       },
     *       "category": {
     *         "id": 1,
     *         "name": "Backend"
     *       }
     *     }
     *   ],
     *   "links": {
     *     "first": "http://localhost:8000/api/posts?page=1",
     *     "last": "http://localhost:8000/api/posts?page=1",
     *     "prev": null,
     *     "next": null
     *   },
     *   "meta": {
     *     "current_page": 1,
     *     "from": 1,
     *     "last_page": 1,
     *     "per_page": 15,
     *     "to": 1,
     *     "total": 1
     *   }
     * }
     * @response 422 scenario="Invalid Query Parameter" {
     *   "message": "The selected direction is invalid.",
     *   "errors": {
     *     "direction": [
     *       "The selected direction is invalid."
     *     ]
     *   }
     * }
     */
    public function index(IndexPostRequest $request): AnonymousResourceCollection
    {

        $validated = $request->validated();
        $sortColumn = $validated['sort'] ?? 'created_at';
        $sortDirection = $validated['direction'] ?? 'desc';

        $currentUser = $request->user('sanctum');
        $posts = Post::query()
            ->with(['category', 'author'])
            ->withCount('comments')
            ->when($validated['category_id'] ?? null, function ($query, $categoryId) {
                return $query->where('category_id', $categoryId);
            })
            ->when($validated['author_id'] ?? null, function ($query, $authorId) {
                return $query->where('author_id', $authorId);
            })
            ->when($validated['search'] ?? null, function ($query, $searchTerm) {
                $query->where(function ($subQuery) use ($searchTerm) {
                    $subQuery->where('title', 'like', '%' . $searchTerm . '%')
                        ->orWhere('body', 'like', '%' . $searchTerm . '%');
                });
            })
            ->where(function ($query) use ($currentUser) {
                $query->published();
                if ($currentUser) {
                    $query->orWhere('author_id', $currentUser->id);
                }
            })
            ->orderBy($sortColumn, $sortDirection)
            ->paginate(15)
            ->withQueryString();

        return PostResource::collection($posts);
    }

    public function show(Request $request, Post $post): PostResource
    {
        $currentUser = $request->user('sanctum');
        if (is_null($post->published_at) && ($currentUser?->id !== $post->author_id)) {
            abort(404);
        }
        $post->load(['category', 'author']);

        return new PostResource($post);
    }

    /**
     * Create a post
     *
     * Creates a new blog post owned by the authenticated user.
     *
     * @authenticated
     *
     * @response 201 scenario="Created" {
     *   "data": {
     *     "id": 2,
     *     "title": "New API Post",
     *     "body": "Body content of the newly created post.",
     *     "published": false,
     *     "published_at": null,
     *     "created_at": "2026-12-07T01:30:00.000000Z",
     *     "author": {
     *       "id": 1,
     *       "name": "Ahmed"
     *     },
     *     "category": {
     *       "id": 1,
     *       "name": "Backend"
     *     }
     *   }
     * }
     * @response 401 scenario="Unauthenticated" {
     *   "message": "Unauthenticated. Please log in."
     * }
     * @response 422 scenario="Validation Error" {
     *   "message": "The title field is required.",
     *   "errors": {
     *     "title": [
     *       "The title field is required."
     *     ]
     *   }
     * }
     */
    public function store(StorePostRequest $request): PostResource
    {
        $validated = $request->validated();
        if ($request->has('tags')) {
            $validated['tags'] = $request->input('tags');
        }
        $post = $this->postService->create($validated, $request->user());

        return new PostResource($post);
    }

    /**
     * Update a post
     *
     * Updates an existing post. Only the post's author is authorized to update it.
     *
     * @authenticated
     *
     * @urlParam post integer required The ID of the post. Example: 1
     *
     * @response 200 scenario="Updated" {
     *   "data": {
     *     "id": 1,
     *     "title": "Updated Post Title",
     *     "body": "Updated post content.",
     *     "published": true,
     *     "published_at": "2026-12-07T01:00:00.000000Z",
     *     "created_at": "2026-12-07T01:00:00.000000Z",
     *     "author": {
     *       "id": 1,
     *       "name": "Ahmed"
     *     },
     *     "category": {
     *       "id": 1,
     *       "name": "Backend"
     *     }
     *   }
     * }
     * @response 401 scenario="Unauthenticated" {
     *   "message": "Unauthenticated. Please log in."
     * }
     * @response 403 scenario="Forbidden" {
     *   "message": "You are not authorized to perform this action."
     * }
     * @response 404 scenario="Not Found" {
     *   "message": "The requested resource was not found."
     * }
     * @response 422 scenario="Validation Error" {
     *   "message": "The title field must be a string.",
     *   "errors": {
     *     "title": [
     *       "The title field must be a string."
     *     ]
     *   }
     * }
     */
    public function update(UpdatePostRequest $request, Post $post): PostResource
    {
        $this->authorize('update', $post);
        $validated = $request->validated();
        if ($request->has('tags')) {
            $validated['tags'] = $request->input('tags');
        }

        $updatedPost = $this->postService->update($post, $validated);

        return new PostResource($post);
    }

    public function publish(Post $post)
    {
        $this->authorize('publish', $post);
        if (is_null($post->published_at)) {
            $post->published_at = Carbon::now();
            $post->save();
        }

        return response()->json(['message' => 'Post published successfully.']);
    }

    public function unpublish(Post $post)
    {
        $this->authorize('unpublish', $post);
        $post->published_at = null;
        $post->save();

        return response()->json(['message' => 'Post sent to draft.']);
    }

    /**
     * Delete a post
     *
     * Soft-deletes a post. Only the post's author is authorized to delete it.
     *
     * @authenticated
     *
     * @urlParam post integer required The ID of the post. Example: 1
     *
     * @response 204 scenario="Deleted"
     * @response 401 scenario="Unauthenticated" {
     *   "message": "Unauthenticated. Please log in."
     * }
     * @response 403 scenario="Forbidden" {
     *   "message": "You are not authorized to perform this action."
     * }
     * @response 404 scenario="Not Found" {
     *   "message": "The requested resource was not found."
     * }
     */
    public function destroy(Post $post): JsonResponse
    {
        $this->authorize('delete', $post);
        $post->delete();

        return response()->json(null, 204);
    }

    public function trashed(): AnonymousResourceCollection
    {
        $posts = Post::onlyTrashed()
            ->where('author_id', Auth::id())
            ->with(['category', 'author'])
            ->paginate(15);

        return PostResource::collection($posts);
    }

    public function restore(Post $post)
    {
        $this->authorize('restore', $post);
        $post->restore();

        return response()->json(['message' => 'Post restored successfully.', 200]);
    }
}

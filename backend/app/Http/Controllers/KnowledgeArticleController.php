<?php

namespace App\Http\Controllers;

use App\Enums\KnowledgeStatus;
use App\Http\Requests\SaveKnowledgeArticleRequest;
use App\Http\Requests\TransitionKnowledgeArticleRequest;
use App\Http\Resources\KnowledgeArticleResource;
use App\Models\KnowledgeArticle;
use App\Queries\KnowledgeLibrary;
use App\Services\KnowledgeWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class KnowledgeArticleController extends Controller
{
    public function __construct(private readonly KnowledgeWriter $writer) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', KnowledgeArticle::class);
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'string', Rule::enum(KnowledgeStatus::class)],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);

        $page = KnowledgeLibrary::filtered($request->user(), $filters)
            ->with($this->relations())
            ->paginate($filters['per_page'] ?? 10, [
                'id', 'category_id', 'author_id', 'updated_by', 'published_by',
                'title', 'summary', 'status', 'version', 'published_at', 'archived_at', 'updated_at',
            ]);

        return response()->json([
            'data' => KnowledgeArticleResource::collection($page->getCollection())->resolve($request),
            'meta' => [
                'total' => $page->total(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
            ],
        ]);
    }

    public function show(KnowledgeArticle $article): KnowledgeArticleResource
    {
        abort_unless(Gate::allows('view', $article), 404);

        return new KnowledgeArticleResource($article->load($this->relations()));
    }

    public function store(SaveKnowledgeArticleRequest $request): JsonResponse
    {
        $article = $this->writer->draft($request->user(), $request->validated());

        return (new KnowledgeArticleResource($article->load($this->relations())))
            ->response()->setStatusCode(201);
    }

    public function update(SaveKnowledgeArticleRequest $request, KnowledgeArticle $article): KnowledgeArticleResource
    {
        $updated = $this->writer->draft($request->user(), $request->validated(), $article);

        return new KnowledgeArticleResource($updated->load($this->relations()));
    }

    public function transition(TransitionKnowledgeArticleRequest $request, KnowledgeArticle $article): KnowledgeArticleResource
    {
        $updated = $this->writer->transition($request->user(), $article, $request->validated());

        return new KnowledgeArticleResource($updated->load($this->relations()));
    }

    private function relations(): array
    {
        $relations = ['category:id,name,slug'];
        if (Gate::allows('manage', KnowledgeArticle::class)) {
            array_push($relations, 'author:id,name', 'editor:id,name', 'publisher:id,name');
        }

        return $relations;
    }
}

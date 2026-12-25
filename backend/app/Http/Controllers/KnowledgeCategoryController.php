<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveKnowledgeCategoryRequest;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Services\KnowledgeWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class KnowledgeCategoryController extends Controller
{
    public function __construct(private readonly KnowledgeWriter $writer) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', KnowledgeArticle::class);
        $admin = Gate::allows('manage', KnowledgeArticle::class);
        $categories = KnowledgeCategory::query()
            ->when(! $admin, fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get($admin ? ['id', 'name', 'slug', 'is_active', 'version'] : ['id', 'name', 'slug']);

        return response()->json(['data' => $categories]);
    }

    public function store(SaveKnowledgeCategoryRequest $request): JsonResponse
    {
        $category = $this->writer->category($request->user(), $request->validated());

        return $this->result($category, 201);
    }

    public function update(SaveKnowledgeCategoryRequest $request, KnowledgeCategory $category): JsonResponse
    {
        $updated = $this->writer->category($request->user(), $request->validated(), $category);

        return $this->result($updated, 200);
    }

    private function result(KnowledgeCategory $category, int $status): JsonResponse
    {
        return response()->json([
            'data' => $category->only(['id', 'name', 'slug', 'is_active', 'version']),
        ], $status);
    }
}

<?php

namespace App\Http\Resources;

use App\Models\KnowledgeArticle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin KnowledgeArticle */
class KnowledgeArticleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $article = $this->resource;
        $user = $request->user();
        $admin = $user->can('manage', KnowledgeArticle::class);
        $editable = $user->can('update', $article);
        $data = [
            'id' => $article->id,
            'title' => $article->title,
            'summary' => $article->summary,
            'category' => $article->category->only(['id', 'name', 'slug']),
            'status' => $article->status->value,
            'published_at' => $article->published_at,
            'updated_at' => $article->updated_at,
            'can_edit' => $editable,
            'can_manage_status' => $admin,
        ];

        if (array_key_exists('body', $article->getAttributes())) {
            $data['body'] = $article->body;
        }
        if ($admin || $editable) {
            $data['version'] = $article->version;
        }
        if ($admin) {
            $data['author'] = $article->author->only(['id', 'name']);
            $data['last_editor'] = $article->editor->only(['id', 'name']);
            $data['publisher'] = $article->publisher?->only(['id', 'name']);
            $data['archived_at'] = $article->archived_at;
        }

        return $data;
    }
}

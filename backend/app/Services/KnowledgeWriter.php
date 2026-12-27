<?php

namespace App\Services;

use App\Enums\KnowledgeStatus;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class KnowledgeWriter
{
    public function draft(User $actor, array $input, ?KnowledgeArticle $existing = null): KnowledgeArticle
    {
        return DB::transaction(function () use ($actor, $input, $existing) {
            if ($existing) {
                $article = $this->lockArticle($existing, (int) $input['version']);
                Gate::forUser($actor)->authorize('update', $article);
            } else {
                Gate::forUser($actor)->authorize('create', KnowledgeArticle::class);
                $article = new KnowledgeArticle();
                $article->author()->associate($actor);
                $article->status = KnowledgeStatus::Draft;
                $article->version = 1;
            }

            if (isset($input['category_id'])) {
                $article->category()->associate($this->activeCategory((int) $input['category_id']));
            }

            $article->fill(array_intersect_key($input, array_flip(['title', 'summary', 'body'])));
            if ($existing && ! $article->isDirty()) {
                return $article;
            }

            if ($existing) {
                $article->version++;
            }
            $article->editor()->associate($actor);
            $article->saveOrFail();
            AuditLog::record($actor, 'article', $existing ? 'updated' : 'created', $article->id);

            return $article;
        }, 3);
    }

    public function transition(User $actor, KnowledgeArticle $existing, array $input): KnowledgeArticle
    {
        return DB::transaction(function () use ($actor, $existing, $input) {
            Gate::forUser($actor)->authorize('manage', KnowledgeArticle::class);
            $article = $this->lockArticle($existing, (int) $input['version']);
            $next = KnowledgeStatus::from($input['status']);
            abort_unless($article->status->canTransitionTo($next), 409, 'Invalid article status transition.');

            if ($next === KnowledgeStatus::Published) {
                $this->activeCategory($article->category_id);
                $article->publisher()->associate($actor);
                $article->published_at = now();
            } else {
                $article->publisher()->dissociate();
                $article->published_at = null;
            }

            $article->archived_at = $next === KnowledgeStatus::Archived ? now() : null;
            $article->status = $next;
            $article->version++;
            $article->editor()->associate($actor);
            $article->saveOrFail();
            AuditLog::record($actor, 'article', $next->value, $article->id);

            return $article;
        }, 3);
    }

    public function category(User $actor, array $input, ?KnowledgeCategory $existing = null): KnowledgeCategory
    {
        Gate::forUser($actor)->authorize('manage', KnowledgeArticle::class);

        try {
            return DB::transaction(function () use ($actor, $input, $existing) {
                if (! $existing) {
                    $category = KnowledgeCategory::create($input)->refresh();
                    AuditLog::record($actor, 'knowledge_category', 'created', $category->id);

                    return $category;
                }

                $category = KnowledgeCategory::query()->lockForUpdate()->findOrFail($existing->id);
                abort_if($category->version !== (int) $input['version'], 409, 'Reload the category before editing.');
                $category->fill(array_intersect_key($input, array_flip(['name', 'is_active'])));
                if (! $category->isDirty()) {
                    return $category;
                }

                if (! $category->is_active && $category->articles()
                    ->where('status', KnowledgeStatus::Published->value)->exists()) {
                    abort(409, 'Unpublish all articles in this category first.');
                }

                $category->version++;
                $category->saveOrFail();
                AuditLog::record($actor, 'knowledge_category', 'updated', $category->id);

                return $category;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            $field = str_contains($e->errorInfo[2] ?? '', 'slug') ? 'slug' : 'name';
            throw ValidationException::withMessages([$field => 'This category '.$field.' already exists.']);
        }
    }

    private function lockArticle(KnowledgeArticle $existing, int $version): KnowledgeArticle
    {
        $article = KnowledgeArticle::query()->lockForUpdate()->findOrFail($existing->id);
        abort_if($article->version !== $version, 409, 'This article changed. Reload before continuing.');

        return $article;
    }

    private function activeCategory(int $id): KnowledgeCategory
    {
        // Publication and deactivation serialize on the same category row.
        $category = KnowledgeCategory::query()->lockForUpdate()->find($id);
        if (! $category?->is_active) {
            throw ValidationException::withMessages(['category_id' => 'Choose an active category.']);
        }

        return $category;
    }
}

<?php

namespace App\Queries;

use App\Enums\KnowledgeStatus;
use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class KnowledgeLibrary
{
    public static function visibleTo(User $user): Builder
    {
        $query = KnowledgeArticle::query();
        if ($user->can('manage', KnowledgeArticle::class)) {
            return $query;
        }
        if (! $user->can('viewAny', KnowledgeArticle::class)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $visible) use ($user) {
            $visible->where('status', KnowledgeStatus::Published->value);
            if ($user->role?->slug === 'technician') {
                $visible->orWhere(fn (Builder $own) => $own
                    ->where('author_id', $user->id)
                    ->where('status', KnowledgeStatus::Draft->value));
            }
        });
    }

    public static function filtered(User $user, array $filters): Builder
    {
        $query = self::visibleTo($user);
        foreach (['category_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }

        if (isset($filters['search'])) {
            // Group all search terms under the visibility constraint.
            $query->where(function (Builder $match) use ($filters) {
                foreach (['title', 'summary', 'body'] as $column) {
                    $match->orWhereRaw("LOCATE(?, `{$column}`) > 0", [$filters['search']]);
                }
            });
        }

        return $query->orderByDesc('updated_at')->orderByDesc('id');
    }
}

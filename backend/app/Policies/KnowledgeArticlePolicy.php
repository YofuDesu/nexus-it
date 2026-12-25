<?php

namespace App\Policies;

use App\Enums\KnowledgeStatus;
use App\Models\KnowledgeArticle;
use App\Models\User;

class KnowledgeArticlePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role?->slug, ['administrator', 'technician', 'requester'], true);
    }

    public function manage(User $user): bool
    {
        return $user->role?->slug === 'administrator';
    }

    public function create(User $user): bool
    {
        return $this->manage($user) || $user->role?->slug === 'technician';
    }

    public function view(User $user, KnowledgeArticle $article): bool
    {
        return $this->manage($user)
            || ($this->viewAny($user) && $article->status === KnowledgeStatus::Published)
            || $this->update($user, $article);
    }

    public function update(User $user, KnowledgeArticle $article): bool
    {
        return $article->status === KnowledgeStatus::Draft
            && ($this->manage($user)
                || ($user->role?->slug === 'technician' && $article->author_id === $user->id));
    }
}

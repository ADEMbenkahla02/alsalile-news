<?php

namespace App\Policies;

use App\Models\Article;
use App\Models\User;

class ArticlePolicy
{
    public function update(User $user, Article $article): bool
    {
        return $user->id === $article->author_id && $article->status !== 'published' && $user->hasPermission('articles.update');
    }

    public function delete(User $user, Article $article): bool
    {
        return $user->id === $article->author_id && $article->status === 'draft' && $user->hasPermission('articles.delete');
    }

    public function submit(User $user, Article $article): bool
    {
        return $user->id === $article->author_id && in_array($article->status, ['draft', 'corrections_requested'], true) && $user->hasPermission('articles.submit');
    }
}

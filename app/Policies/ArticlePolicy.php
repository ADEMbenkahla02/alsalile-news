<?php

namespace App\Policies;

use App\Models\Article;
use App\Models\User;
use App\Services\PublicationDelegationService;

class ArticlePolicy
{
    public function __construct(private PublicationDelegationService $delegations) {}

    public function view(User $user, Article $article): bool
    {
        return $user->isEditorInChief() ||
            ($user->isJournalist() && $user->id === $article->author_id);
    }

    public function viewAny(User $user): bool
    {
        return $user->isEditorInChief() ||
            $user->isJournalist();
    }

    public function create(User $user): bool
    {
        return $user->isEditorInChief() ||
            ($user->isJournalist() && $user->hasPermission('articles.create'));
    }

    public function update(User $user, Article $article): bool
    {
        if (in_array($article->status, ['scheduled', 'archived'], true)) {
            return false;
        }

        return $user->isEditorInChief() ||
            ($user->isJournalist() &&
                $user->id === $article->author_id &&
                $article->status !== 'approved' &&
                $article->status !== 'published' &&
                $user->hasPermission('articles.update'));
    }

    public function delete(User $user, Article $article): bool
    {
        return $user->isEditorInChief() ||
            ($user->isJournalist() &&
                $user->id === $article->author_id &&
                $article->status === 'draft' &&
                $user->hasPermission('articles.delete'));
    }

    public function submit(User $user, Article $article): bool
    {
        return $user->isJournalist() &&
            $user->id === $article->author_id &&
            in_array($article->status, ['draft', 'corrections_requested'], true) &&
            $user->hasPermission('articles.submit');
    }

    public function publish(User $user, Article $article): bool
    {
        if (! $user->is_active || $user->trashed() || $article->status !== 'approved' || ! $article->hasCurrentApproval()) {
            return false;
        }

        if ($user->isEditorInChief()) {
            return $user->hasPermission('articles.publish');
        }

        return $user->isJournalist() &&
            $user->id === $article->author_id &&
            $this->delegations->canPublish($user, $article);
    }

    public function review(User $user): bool
    {
        return $user->is_active && ! $user->trashed() && $user->isEditorInChief();
    }

    public function schedule(User $user, Article $article): bool
    {
        return $this->publish($user, $article);
    }

    public function archive(User $user, Article $article): bool
    {
        return $user->is_active &&
            ! $user->trashed() &&
            $user->isEditorInChief() &&
            $user->hasPermission('articles.delete') &&
            $article->status === 'published';
    }
}

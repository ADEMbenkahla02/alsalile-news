<?php

namespace App\Services;

use App\Models\Article;
use App\Models\PublicationDelegation;
use App\Models\User;

class PublicationDelegationService
{
    public function canPublish(User $journalist, Article $article): bool
    {
        if (! $journalist->is_active || $journalist->trashed() || ! $journalist->isJournalist()) {
            return false;
        }

        $delegation = PublicationDelegation::query()
            ->where('journalist_id', $journalist->id)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->lockForUpdate()
            ->latest('starts_at')
            ->get()
            ->first(fn (PublicationDelegation $item) => $this->scopeAllows($item, $article));

        return $delegation !== null;
    }

    private function scopeAllows(PublicationDelegation $delegation, Article $article): bool
    {
        $scope = $delegation->scope ?? [];
        if (($scope['operations'] ?? null) !== ['publish'] || ! array_key_exists('global', $scope)) {
            return false;
        }

        if ($scope['global'] === true) {
            return ! array_key_exists('section_ids', $scope) && ! array_key_exists('category_ids', $scope);
        }

        if ($scope['global'] !== false) {
            return false;
        }

        $sectionIds = $scope['section_ids'] ?? [];
        $categoryIds = $scope['category_ids'] ?? [];
        if ($sectionIds === [] && $categoryIds === []) {
            return false;
        }

        if ($sectionIds !== [] && ! in_array($article->section_id, array_map('intval', $sectionIds), true)) {
            return false;
        }

        return $categoryIds === [] ||
            ($article->category_id !== null && in_array($article->category_id, array_map('intval', $categoryIds), true));
    }
}

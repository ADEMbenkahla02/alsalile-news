<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class PublicArticleCacheInvalidator
{
    public function invalidate(): void
    {
        Cache::add('articles:cache-version', 1);
        Cache::increment('articles:cache-version');
    }
}

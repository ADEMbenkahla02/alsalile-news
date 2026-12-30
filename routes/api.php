<?php

use App\Http\Controllers\Api\V1\ArticleController;
use App\Http\Controllers\Api\V1\ArticleVersionController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CategoryManagementController;
use App\Http\Controllers\Api\V1\JournalistController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\MediaDeliveryController;
use App\Http\Controllers\Api\V1\PublicationDelegationController;
use App\Http\Controllers\Api\V1\SectionManagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::get('articles', [ArticleController::class, 'index']);
    Route::get('articles/{article}', [ArticleController::class, 'show']);
    Route::get('articles/{article}/media/{media}', [MediaDeliveryController::class, 'publicArticleMedia'])->name('api.v1.articles.media');
    Route::get('sections', [CatalogController::class, 'sections']);
    Route::get('sections/{section}', [CatalogController::class, 'section']);
    Route::get('editions', [CatalogController::class, 'editions']);
    Route::get('editions/{edition}', [CatalogController::class, 'edition']);
    Route::get('sports', [CatalogController::class, 'sports']);
    Route::get('competitions', [CatalogController::class, 'competitions']);
    Route::get('matches', [CatalogController::class, 'matches']);
    Route::get('standings', [CatalogController::class, 'standings']);
    Route::middleware(['auth:sanctum', 'active-user'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::get('editorial/articles', [ArticleController::class, 'editorialIndex']);
        Route::get('editorial/review-queue', [ArticleController::class, 'reviewQueue']);
        Route::get('articles/{article}/management', [ArticleController::class, 'managementShow']);
        Route::get('articles/{article}/history', [ArticleController::class, 'history']);
        Route::get('articles/{article}/versions', [ArticleVersionController::class, 'index']);
        Route::post('articles/{article}/versions/{version}/restore', [ArticleVersionController::class, 'restore']);
        Route::post('articles', [ArticleController::class, 'store']);
        Route::match(['put', 'patch'], 'articles/{article}', [ArticleController::class, 'update']);
        Route::delete('articles/{article}', [ArticleController::class, 'destroy']);
        Route::post('articles/{article}/submit', [ArticleController::class, 'submit']);
        Route::post('articles/{article}/start-review', [ArticleController::class, 'startReview']);
        Route::post('articles/{article}/approve', [ArticleController::class, 'approve']);
        Route::post('articles/{article}/request-corrections', [ArticleController::class, 'requestCorrections']);
        Route::post('articles/{article}/reject', [ArticleController::class, 'reject']);
        Route::post('articles/{article}/publish', [ArticleController::class, 'publish']);
        Route::post('articles/{article}/schedule', [ArticleController::class, 'schedule']);
        Route::post('articles/{article}/archive', [ArticleController::class, 'archive']);
        Route::get('media', [MediaController::class, 'index']);
        Route::post('media', [MediaController::class, 'store']);
        Route::match(['put', 'patch'], 'media/{media}', [MediaController::class, 'update']);
        Route::get('editorial/sections', [SectionManagementController::class, 'index']);
        Route::post('editorial/sections', [SectionManagementController::class, 'store']);
        Route::match(['put', 'patch'], 'editorial/sections/{section}', [SectionManagementController::class, 'update']);
        Route::delete('editorial/sections/{section}', [SectionManagementController::class, 'destroy']);
        Route::get('editorial/categories', [CategoryManagementController::class, 'index']);
        Route::post('editorial/categories', [CategoryManagementController::class, 'store']);
        Route::match(['put', 'patch'], 'editorial/categories/{category}', [CategoryManagementController::class, 'update']);
        Route::delete('editorial/categories/{category}', [CategoryManagementController::class, 'destroy']);

        Route::get('journalists', [JournalistController::class, 'index']);
        Route::post('journalists', [JournalistController::class, 'store']);
        Route::get('journalists/{journalist}', [JournalistController::class, 'show']);
        Route::match(['put', 'patch'], 'journalists/{journalist}', [JournalistController::class, 'update']);
        Route::post('journalists/{journalist}/deactivate', [JournalistController::class, 'deactivate']);
        Route::post('journalists/{journalist}/reactivate', [JournalistController::class, 'reactivate']);
        Route::delete('journalists/{journalist}', [JournalistController::class, 'remove']);

        Route::get('publication-delegations', [PublicationDelegationController::class, 'index']);
        Route::post('publication-delegations', [PublicationDelegationController::class, 'store']);
        Route::post('publication-delegations/{delegation}/revoke', [PublicationDelegationController::class, 'revoke']);

        Route::get('audit-logs', [AuditLogController::class, 'index']);
        Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show']);
    });
});

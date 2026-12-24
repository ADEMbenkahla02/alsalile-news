<?php

use App\Http\Controllers\Api\V1\ArticleController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\MediaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::get('articles', [ArticleController::class, 'index']);
    Route::get('articles/{article}', [ArticleController::class, 'show']);
    Route::get('sections', [CatalogController::class, 'sections']);
    Route::get('sections/{section}', [CatalogController::class, 'section']);
    Route::get('editions', [CatalogController::class, 'editions']);
    Route::get('editions/{edition}', [CatalogController::class, 'edition']);
    Route::get('sports', [CatalogController::class, 'sports']);
    Route::get('competitions', [CatalogController::class, 'competitions']);
    Route::get('matches', [CatalogController::class, 'matches']);
    Route::get('standings', [CatalogController::class, 'standings']);
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('articles', [ArticleController::class, 'store']);
        Route::match(['put', 'patch'], 'articles/{article}', [ArticleController::class, 'update']);
        Route::delete('articles/{article}', [ArticleController::class, 'destroy']);
        Route::post('articles/{article}/submit', [ArticleController::class, 'submit']);
        Route::post('articles/{article}/approve', [ArticleController::class, 'approve']);
        Route::post('articles/{article}/request-corrections', [ArticleController::class, 'requestCorrections']);
        Route::post('articles/{article}/reject', [ArticleController::class, 'reject']);
        Route::post('articles/{article}/publish', [ArticleController::class, 'publish']);
        Route::get('media', [MediaController::class, 'index']);
        Route::post('media', [MediaController::class, 'store']);
    });
});

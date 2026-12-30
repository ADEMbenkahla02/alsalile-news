<?php

use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\Api\V1\MediaDeliveryController;
use App\Http\Controllers\EditorialSessionController;
use App\Http\Controllers\EditorialWorkspaceController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\PublicHomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicHomeController::class, 'index'])->name('home');

Route::get('/login', [EditorialSessionController::class, 'create'])->name('login');
Route::get('/editorial/login', [EditorialSessionController::class, 'create'])->name('editorial.login.legacy');
Route::get('/redacteur/connect', [EditorialSessionController::class, 'create'])->name('editorial.login');
Route::post('/editorial/login', [EditorialSessionController::class, 'store'])->middleware('throttle:account-login');
Route::post('/redacteur/connect', [EditorialSessionController::class, 'store'])->middleware('throttle:account-login')->name('editorial.login.store');
Route::get('/admin/connect', [AdminSessionController::class, 'create'])->name('admin.connect');
Route::post('/admin/connect', [AdminSessionController::class, 'store'])->middleware('throttle:account-login')->name('admin.login');

Route::post('/admin/logout', [AdminSessionController::class, 'destroy'])
    ->middleware(['auth:admin', 'active-user'])
    ->name('admin.logout');

Route::middleware(['auth:admin', 'active-user', 'password-change'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [AdminUserController::class, 'dashboard'])->name('dashboard');
    Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('users/create', [AdminUserController::class, 'create'])->name('users.create');
    Route::post('users', [AdminUserController::class, 'store'])->name('users.store');
    Route::get('users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
    Route::put('users/{user}', [AdminUserController::class, 'update'])->name('users.update');
    Route::post('users/{user}/password', [AdminUserController::class, 'resetPassword'])->name('users.password');
    Route::get('password', [PasswordChangeController::class, 'edit'])->name('password.edit');
    Route::put('password', [PasswordChangeController::class, 'update'])->name('password.update');
});

Route::middleware(['auth:web', 'active-user', 'password-change'])->prefix('editorial')->name('editorial.')->group(function (): void {
    Route::post('logout', [EditorialSessionController::class, 'destroy'])->name('logout');
    Route::get('password', [PasswordChangeController::class, 'edit'])->name('password.edit');
    Route::put('password', [PasswordChangeController::class, 'update'])->name('password.update');
    Route::get('/', [EditorialWorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::get('articles', [EditorialWorkspaceController::class, 'index'])->name('articles.index');
    Route::get('articles/review-queue', [EditorialWorkspaceController::class, 'reviewQueue'])->name('articles.review-queue');
    Route::get('articles/create', [EditorialWorkspaceController::class, 'create'])->name('articles.create');
    Route::post('articles', [EditorialWorkspaceController::class, 'store'])->name('articles.store');
    Route::get('articles/{article}/history', [EditorialWorkspaceController::class, 'history'])->name('articles.history');
    Route::get('articles/{article}/edit', [EditorialWorkspaceController::class, 'edit'])->name('articles.edit');
    Route::put('articles/{article}', [EditorialWorkspaceController::class, 'update'])->name('articles.update');
    Route::post('articles/{article}/submit', [EditorialWorkspaceController::class, 'submit'])->name('articles.submit');
    Route::post('articles/{article}/start-review', [EditorialWorkspaceController::class, 'startReview'])->name('articles.start-review');
    Route::post('articles/{article}/approve', [EditorialWorkspaceController::class, 'approve'])->name('articles.approve');
    Route::post('articles/{article}/request-corrections', [EditorialWorkspaceController::class, 'requestCorrections'])->name('articles.request-corrections');
    Route::post('articles/{article}/reject', [EditorialWorkspaceController::class, 'reject'])->name('articles.reject');
    Route::post('articles/{article}/publish', [EditorialWorkspaceController::class, 'publish'])->name('articles.publish');
    Route::post('articles/{article}/schedule', [EditorialWorkspaceController::class, 'schedule'])->name('articles.schedule');
    Route::post('articles/{article}/archive', [EditorialWorkspaceController::class, 'archive'])->name('articles.archive');
    Route::get('articles/{article}/preview', [EditorialWorkspaceController::class, 'preview'])->name('articles.preview');
    Route::post('articles/{article}/versions/{version}/restore', [EditorialWorkspaceController::class, 'restoreVersion'])->name('articles.versions.restore');
    Route::get('media', [EditorialWorkspaceController::class, 'mediaIndex'])->name('media.index');
    Route::get('media/{media}/file', [MediaDeliveryController::class, 'editorialMedia'])->name('media.file');
    Route::post('media', [EditorialWorkspaceController::class, 'storeMedia'])->name('media.store');
    Route::patch('media/{media}', [EditorialWorkspaceController::class, 'updateMedia'])->name('media.update');
    Route::get('sections', [EditorialWorkspaceController::class, 'sectionsIndex'])->name('sections.index');
    Route::post('sections', [EditorialWorkspaceController::class, 'storeSection'])->name('sections.store');
    Route::put('sections/{section}', [EditorialWorkspaceController::class, 'updateSection'])->name('sections.update');
    Route::delete('sections/{section}', [EditorialWorkspaceController::class, 'destroySection'])->name('sections.destroy');
    Route::post('categories', [EditorialWorkspaceController::class, 'storeCategory'])->name('categories.store');
    Route::put('categories/{category}', [EditorialWorkspaceController::class, 'updateCategory'])->name('categories.update');
    Route::delete('categories/{category}', [EditorialWorkspaceController::class, 'destroyCategory'])->name('categories.destroy');
});

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleVersion;
use App\Services\ArticleVersionManager;
use App\Services\AuditLogger;
use App\Services\PublicArticleCacheInvalidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ArticleVersionController extends Controller
{
    public function index(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('view', $article), 403);

        return response()->json(['data' => $article->versions()->with('author:id,name')->orderByDesc('version_number')->get()]);
    }

    public function restore(
        Request $request,
        Article $article,
        ArticleVersion $version,
        ArticleVersionManager $versionManager,
        AuditLogger $auditLogger,
        PublicArticleCacheInvalidator $cacheInvalidator,
    ): JsonResponse {
        abort_unless($request->user()->can('update', $article), 403);

        [$article, $createdVersion] = DB::transaction(function () use ($article, $version, $request, $versionManager, $auditLogger): array {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless($request->user()->can('update', $article), 403);
            $version = $article->versions()->findOrFail($version->id);
            $oldValues = $article->only(['title', 'content', 'status']);
            $createdVersion = $versionManager->restore($version, $article, $request->user());
            $article->refresh();
            $auditLogger->log(
                'article.version_restored',
                $article,
                ['restored_version' => $version->version_number],
                $oldValues,
                $article->only(['title', 'content', 'status']),
                $request,
            );

            return [$article, $createdVersion];
        });

        $cacheInvalidator->invalidate();

        return response()->json(['data' => $article, 'version' => $createdVersion], 201);
    }
}

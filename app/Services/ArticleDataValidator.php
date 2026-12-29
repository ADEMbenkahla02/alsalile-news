<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Category;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ArticleDataValidator
{
    /**
     * @return array<string, mixed>
     */
    public function validate(Request $request, User $user, ?Article $article = null): array
    {
        $creating = $article === null;
        if (! $user->isEditorInChief() && $request->exists('published_at')) {
            throw ValidationException::withMessages(['published_at' => ['Seul le rédacteur en chef peut modifier la date de publication.']]);
        }

        $data = $request->validate([
            'section_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:sections,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'locale' => [$creating ? 'required' : 'sometimes', 'in:ar,fr,en'],
            'title' => $creating ? ['required', 'string', 'max:255'] : ['sometimes', 'required', 'string', 'max:255'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:255'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'byline' => ['sometimes', 'nullable', 'string', 'max:255'],
            'content' => $creating ? ['required', 'string', 'max:250000'] : ['sometimes', 'required', 'string', 'max:250000'],
            'sources' => ['sometimes', 'nullable', 'array', 'max:20'],
            'sources.*' => ['nullable', 'string', 'max:2048'],
            'keywords' => ['sometimes', 'nullable', 'array', 'max:30'],
            'keywords.*' => ['nullable', 'string', 'max:100'],
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'canonical_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'scheduled_at' => ['sometimes', 'nullable', 'date'],
            'published_at' => ['sometimes', 'nullable', 'date'],
            'related_article_ids' => ['sometimes', 'nullable', 'array', 'max:10'],
            'related_article_ids.*' => ['nullable', 'integer', 'distinct', 'exists:articles,id'],
            'media_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'media_ids.*' => ['nullable', 'integer', 'distinct', 'exists:media,id'],
            'change_note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if ($creating && array_key_exists('published_at', $data)) {
            throw ValidationException::withMessages(['published_at' => ['La date de publication est définie par le flux éditorial.']]);
        }

        foreach (['sources', 'keywords', 'related_article_ids', 'media_ids'] as $listField) {
            if (isset($data[$listField]) && is_array($data[$listField])) {
                $data[$listField] = array_values(array_filter(
                    $data[$listField],
                    static fn ($value): bool => $value !== null && (! is_string($value) || trim($value) !== ''),
                ));
            }
        }

        $sectionId = (int) ($data['section_id'] ?? $article?->section_id);
        $categoryId = $data['category_id'] ?? $article?->category_id;
        if ($categoryId !== null && ! Category::query()->whereKey($categoryId)->where('section_id', $sectionId)->exists()) {
            throw ValidationException::withMessages(['category_id' => ['La sous-rubrique ne correspond pas à la rubrique sélectionnée.']]);
        }

        $relatedArticleIds = array_map('intval', $data['related_article_ids'] ?? []);
        if ($article !== null && in_array($article->id, $relatedArticleIds, true)) {
            throw ValidationException::withMessages(['related_article_ids' => ['Un article ne peut pas être associé à lui-même.']]);
        }
        if (
            isset($data['related_article_ids']) &&
            Article::query()->whereIn('id', $relatedArticleIds)->count() !== count($relatedArticleIds)
        ) {
            throw ValidationException::withMessages(['related_article_ids' => ['Un article lié est introuvable.']]);
        }

        $mediaIds = array_map(
            'intval',
            $data['media_ids'] ?? $article?->media()->pluck('media.id')->all() ?? [],
        );
        $content = $data['content'] ?? $article?->content ?? '';
        preg_match_all('#(?:https?://[^/]+)?/editorial/media/([1-9][0-9]*)/file#i', $content, $mediaReferences);
        $unattachedMediaIds = array_diff(array_map('intval', $mediaReferences[1]), $mediaIds);
        if ($unattachedMediaIds !== []) {
            throw ValidationException::withMessages([
                'media_ids' => ['Chaque média local utilisé dans le contenu doit également être joint à l’article.'],
            ]);
        }

        if (! $user->isEditorInChief() && isset($data['media_ids'])) {
            $ownedMediaCount = Media::query()
                ->whereIn('id', $mediaIds)
                ->where('uploaded_by', $user->id)
                ->count();

            if ($ownedMediaCount !== count($mediaIds)) {
                throw ValidationException::withMessages(['media_ids' => ['Seuls vos propres médias peuvent être ajoutés à un article.']]);
            }
        }

        return $data;
    }
}

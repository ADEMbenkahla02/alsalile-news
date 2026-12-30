<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LogicException;

class Article extends Model
{
    use SoftDeletes;

    private const APPROVAL_CONTENT_ATTRIBUTES = [
        'author_id',
        'section_id',
        'category_id',
        'locale',
        'slug',
        'title',
        'subtitle',
        'summary',
        'content',
        'title_ar',
        'byline',
        'cover_path',
        'sources',
        'keywords',
        'seo_title',
        'seo_description',
        'canonical_url',
        'scheduled_at',
    ];

    protected $fillable = ['author_id', 'section_id', 'category_id', 'locale', 'slug', 'title', 'title_ar', 'subtitle', 'summary', 'byline', 'content', 'cover_path', 'status', 'sources', 'keywords', 'seo_title', 'seo_description', 'canonical_url', 'scheduled_at', 'published_at'];

    protected $hidden = ['approved_content_hash'];

    private bool $publicationTransitionAuthorized = false;

    private bool $scheduledTransitionAuthorized = false;

    private bool $scheduledPublicationTransitionAuthorized = false;

    private bool $archiveTransitionAuthorized = false;

    protected function casts(): array
    {
        return [
            'sources' => 'array',
            'keywords' => 'array',
            'published_at' => 'datetime',
            'scheduled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Article $article): void {
            if (in_array($article->status, ['approved', 'published', 'scheduled', 'archived'], true)) {
                throw new LogicException('Articles must enter the editorial workflow before approval or publication.');
            }
        });

        static::updating(function (Article $article): void {
            $isAuthorizedSchedule = $article->scheduledTransitionAuthorized &&
                $article->isDirty('scheduled_at') &&
                $article->status === 'scheduled' &&
                $article->getRawOriginal('status') === 'approved';

            if ($article->isDirty(self::APPROVAL_CONTENT_ATTRIBUTES) && ! $isAuthorizedSchedule) {
                $persistedAttributes = DB::table($article->getTable())
                    ->where($article->getKeyName(), $article->getKey())
                    ->first(['status', 'approved_content_hash']);

                if ($persistedAttributes !== null) {
                    $article->status = $persistedAttributes->status;
                    $article->syncOriginalAttribute('status');
                    $article->approved_content_hash = $persistedAttributes->approved_content_hash;
                    $article->syncOriginalAttribute('approved_content_hash');
                }

                $article->approved_content_hash = null;

                if (in_array($article->getRawOriginal('status'), ['submitted', 'approved', 'rejected', 'published', 'scheduled'], true)) {
                    $article->status = 'submitted';
                }

                if ($article->getRawOriginal('status') === 'published') {
                    $article->published_at = null;
                }
            }

            if ($article->isDirty('status') && $article->status === 'published') {
                $isImmediatePublication = $article->publicationTransitionAuthorized &&
                    $article->getRawOriginal('status') === 'approved';
                $isScheduledPublication = $article->scheduledPublicationTransitionAuthorized &&
                    $article->getRawOriginal('status') === 'scheduled' &&
                    $article->scheduled_at !== null &&
                    $article->scheduled_at->lessThanOrEqualTo(now()) &&
                    $article->hasCurrentApproval();

                if ((! $isImmediatePublication && ! $isScheduledPublication) || ! $article->hasCurrentApproval()) {
                    throw new LogicException('Articles can only be published from an authorized, currently approved version.');
                }
            }

            if (
                $article->isDirty('status') &&
                $article->status === 'scheduled' &&
                (
                    ! $article->scheduledTransitionAuthorized ||
                    $article->getRawOriginal('status') !== 'approved' ||
                    ! $article->hasCurrentApproval()
                )
            ) {
                throw new LogicException('Only an approved article with current approval can be scheduled.');
            }

            if (
                $article->isDirty('status') &&
                $article->status === 'archived' &&
                (! $article->archiveTransitionAuthorized || $article->getRawOriginal('status') !== 'published')
            ) {
                throw new LogicException('Only a published article can be archived through the editorial workflow.');
            }

            if ($article->isDirty('status') && $article->status === 'approved' && ! $article->hasCurrentApproval()) {
                throw new LogicException('Approved articles must have a current editorial approval.');
            }

            if (
                $article->isDirty('status') &&
                $article->status !== 'approved' &&
                $article->status !== 'published' &&
                $article->getRawOriginal('status') === 'approved'
            ) {
                $article->approved_content_hash = null;
            }
        });
    }

    public function publishFor(User $user): bool
    {
        if (! Gate::forUser($user)->allows('publish', $this)) {
            return false;
        }

        $this->publicationTransitionAuthorized = true;

        try {
            $this->update(['status' => 'published', 'published_at' => now()]);
        } finally {
            $this->publicationTransitionAuthorized = false;
        }

        return true;
    }

    public function scheduleFor(User $user, Carbon $scheduledAt): bool
    {
        if (! Gate::forUser($user)->allows('schedule', $this) ||
            $this->status !== 'approved' ||
            ! $this->hasCurrentApproval() ||
            $scheduledAt->lessThanOrEqualTo(now())) {
            return false;
        }

        $this->scheduledTransitionAuthorized = true;

        try {
            $this->scheduled_at = $scheduledAt;
            $this->approved_content_hash = $this->publicationContentHash();
            $this->status = 'scheduled';
            $this->save();
            $this->refresh();
            $this->approved_content_hash = $this->publicationContentHash();
            $this->save();
        } finally {
            $this->scheduledTransitionAuthorized = false;
        }

        return true;
    }

    public function publishWhenScheduled(): bool
    {
        if ($this->status !== 'scheduled' ||
            $this->scheduled_at === null ||
            $this->scheduled_at->greaterThan(now()) ||
            ! $this->hasCurrentApproval()) {
            return false;
        }

        $this->scheduledPublicationTransitionAuthorized = true;

        try {
            $this->update(['status' => 'published', 'published_at' => now()]);
        } finally {
            $this->scheduledPublicationTransitionAuthorized = false;
        }

        return true;
    }

    public function returnScheduledArticleToReview(): bool
    {
        if ($this->status !== 'scheduled' || $this->hasCurrentApproval()) {
            return false;
        }

        $this->scheduled_at = null;
        $this->approved_content_hash = null;
        $this->status = 'submitted';
        $this->save();

        return true;
    }

    public function archiveFor(User $user): bool
    {
        if (! Gate::forUser($user)->allows('archive', $this)) {
            return false;
        }

        $this->archiveTransitionAuthorized = true;

        try {
            $this->update(['status' => 'archived', 'published_at' => null]);
        } finally {
            $this->archiveTransitionAuthorized = false;
        }

        return true;
    }

    public function publicationContentHash(): string
    {
        $content = [];
        foreach (self::APPROVAL_CONTENT_ATTRIBUTES as $attribute) {
            $content[$attribute] = $this->getAttribute($attribute);
        }

        $content['tag_ids'] = $this->tags()
            ->orderBy('tags.id')
            ->pluck('tags.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $content['media_ids'] = $this->media()
            ->orderBy('media.id')
            ->pluck('media.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $content['related_article_ids'] = $this->relatedArticles()
            ->orderBy('articles.id')
            ->pluck('articles.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function hasCurrentApproval(): bool
    {
        $approvedContentHash = $this->approved_content_hash;

        return is_string($approvedContentHash) &&
            hash_equals($approvedContentHash, $this->publicationContentHash());
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'draft' => 'Brouillon',
            'in_review' => 'En revue',
            'scheduled' => 'Programmé',
            'archived' => 'Archivé',
            'submitted' => 'Soumis à la relecture',
            'approved' => 'Approuvé',
            'rejected' => 'Rejeté',
            'corrections_requested' => 'Corrections demandées',
            'published' => 'Publié',
            default => $this->status,
        };
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ArticleVersion::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'auditable_id')
            ->where('auditable_type', self::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class)->withPivot('sort_order');
    }

    public function relatedArticles(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'article_related', 'article_id', 'related_article_id')
            ->withPivot('sort_order');
    }
}

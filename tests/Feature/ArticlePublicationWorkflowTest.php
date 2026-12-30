<?php

namespace Tests\Feature;

use App\Jobs\PublishScheduledArticle;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PublicArticleCacheInvalidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ArticlePublicationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_journalist_and_editor_complete_review_corrections_and_immediate_publication(): void
    {
        Cache::put('articles:cache-version', 1);
        $journalist = $this->createJournalist('cycle');
        $editor = $this->createEditor();
        $article = $this->createArticle($journalist, 'cycle-story');

        $this->actingAs($journalist)
            ->post(route('editorial.articles.submit', $article))
            ->assertRedirect(route('editorial.articles.index'));
        $this->assertSame('submitted', $article->refresh()->status);

        $this->actingAs($editor)
            ->get(route('editorial.articles.review-queue'))
            ->assertOk()
            ->assertSee($article->title);
        $this->post(route('editorial.articles.start-review', $article))
            ->assertRedirect(route('editorial.articles.edit', $article));
        $this->assertSame('in_review', $article->refresh()->status);

        $this->post(route('editorial.articles.request-corrections', $article))
            ->assertSessionHasErrors('reason');
        $this->assertSame('in_review', $article->refresh()->status);
        $this->post(route('editorial.articles.request-corrections', $article), ['reason' => 'Ajouter la source primaire.'])
            ->assertRedirect(route('editorial.articles.edit', $article));
        $this->assertSame('corrections_requested', $article->refresh()->status);
        $this->assertSame(2, Cache::get('articles:cache-version'));

        $this->actingAs($journalist)
            ->get(route('editorial.articles.history', $article))
            ->assertOk()
            ->assertSee('Ajouter la source primaire.');
        $this->put(route('editorial.articles.update', $article), [
            'title' => 'Article corrigé',
            'content' => '<p>Source primaire ajoutée.</p>',
            'change_note' => 'Ajout de la source demandée',
        ])->assertRedirect(route('editorial.articles.edit', $article));
        $this->assertSame('corrections_requested', $article->refresh()->status);
        $this->post(route('editorial.articles.submit', $article))
            ->assertRedirect(route('editorial.articles.index'));
        $this->assertSame('submitted', $article->refresh()->status);

        $this->actingAs($editor)
            ->post(route('editorial.articles.start-review', $article))
            ->assertRedirect(route('editorial.articles.edit', $article));
        $this->post(route('editorial.articles.approve', $article))
            ->assertRedirect(route('editorial.articles.edit', $article));
        $this->assertSame('approved', $article->refresh()->status);
        $this->assertNotNull($article->approved_content_hash);
        $this->assertSame(4, Cache::get('articles:cache-version'));

        $this->post(route('editorial.articles.publish', $article))
            ->assertRedirect(route('editorial.articles.edit', $article));
        $this->assertSame('published', $article->refresh()->status);
        $this->assertNotNull($article->published_at);
        $this->assertLessThanOrEqual(now()->timestamp, $article->published_at->timestamp);
        $this->getJson('/api/v1/articles/'.$article->id)->assertOk();
        $this->assertSame(5, Cache::get('articles:cache-version'));

        $this->assertSame([
            'article.published',
            'article.approved',
            'article.review_started',
            'article.submitted',
            'article.updated',
            'article.corrections_requested',
            'article.review_started',
            'article.submitted',
        ], $article->history()->pluck('action')->all());
    }

    public function test_editor_can_reject_and_archive_while_rejected_articles_stay_private(): void
    {
        Cache::put('articles:cache-version', 1);
        $author = $this->createJournalist('decision');
        $editor = $this->createEditor();
        $rejected = $this->createArticle($author, 'rejected-story', 'submitted');
        $published = $this->createArticle($author, 'archived-story', 'submitted');

        $this->actingAs($editor)
            ->post(route('editorial.articles.reject', $rejected), ['reason' => 'Hors ligne éditoriale.'])
            ->assertRedirect(route('editorial.articles.edit', $rejected));
        $this->assertSame('rejected', $rejected->refresh()->status);
        $this->post(route('editorial.articles.publish', $rejected))->assertForbidden();
        $this->getJson('/api/v1/articles/'.$rejected->id)->assertNotFound();

        $this->post(route('editorial.articles.approve', $published));
        $this->post(route('editorial.articles.publish', $published));
        $this->assertSame('published', $published->refresh()->status);
        $this->getJson('/api/v1/articles/'.$published->id)->assertOk();
        $this->post(route('editorial.articles.archive', $published))
            ->assertRedirect(route('editorial.articles.index'));

        $this->assertSame('archived', $published->refresh()->status);
        $this->assertNull($published->published_at);
        $this->getJson('/api/v1/articles/'.$published->id)->assertNotFound();
        $this->assertSame(5, Cache::get('articles:cache-version'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'article.archived',
            'auditable_id' => $published->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'article.rejected',
            'auditable_id' => $rejected->id,
        ]);
    }

    public function test_scheduled_publication_uses_tunis_time_database_queue_and_idempotent_job(): void
    {
        $this->travelTo(Carbon::parse('2027-01-14 07:59:00', 'UTC'));
        Cache::put('articles:cache-version', 1);
        config(['queue.default' => 'database']);
        $journalist = $this->createJournalist('scheduled');
        $editor = $this->createEditor();
        $article = $this->createArticle($journalist, 'scheduled-story', 'submitted');

        $this->actingAs($editor)
            ->post(route('editorial.articles.approve', $article))
            ->assertRedirect(route('editorial.articles.edit', $article));
        $this->post(route('editorial.articles.schedule', $article), [
            'scheduled_for' => '2027-01-14T10:30',
        ])->assertRedirect(route('editorial.articles.edit', $article));

        $this->assertSame('scheduled', $article->refresh()->status);
        $this->assertTrue($article->hasCurrentApproval());
        $this->assertSame('2027-01-14 09:30:00', $article->scheduled_at->utc()->format('Y-m-d H:i:s'));
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();
        $this->assertSame(3, Cache::get('articles:cache-version'));

        $this->travelTo(Carbon::parse('2027-01-14 09:29:00', 'UTC'));
        $this->artisan('articles:dispatch-scheduled')->assertSuccessful();
        $this->assertSame(0, DB::table('jobs')->count());

        $this->travelTo(Carbon::parse('2027-01-14 09:30:00', 'UTC'));
        $this->artisan('articles:dispatch-scheduled')->assertSuccessful();
        $this->artisan('articles:dispatch-scheduled')->assertSuccessful();
        $this->assertSame(1, DB::table('jobs')->count());
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->assertSuccessful();
        $this->assertSame(0, DB::table('jobs')->count());

        $article->refresh();
        $this->assertSame('published', $article->status);
        $this->assertSame('2027-01-14 09:30:00', $article->published_at->utc()->format('Y-m-d H:i:s'));
        $this->getJson('/api/v1/articles/'.$article->id)->assertOk();
        $this->assertSame(4, Cache::get('articles:cache-version'));

        (new PublishScheduledArticle($article->id))->handle(
            app(PublicArticleCacheInvalidator::class),
            app(AuditLogger::class),
        );
        $this->assertSame(4, Cache::get('articles:cache-version'));
        $this->assertSame(1, AuditLog::query()->where('action', 'article.published')->where('auditable_id', $article->id)->count());
    }

    public function test_journalists_cannot_review_schedule_or_archive_articles(): void
    {
        $journalist = $this->createJournalist('restricted');
        $otherJournalist = $this->createJournalist('another');
        $editor = $this->createEditor();
        $submitted = $this->createArticle($journalist, 'restricted-submitted', 'submitted');
        $published = $this->createArticle($journalist, 'restricted-published', 'submitted');
        $approved = $this->createArticle($journalist, 'restricted-approved', 'submitted');
        $otherArticle = $this->createArticle($otherJournalist, 'another-article');

        $this->actingAs($editor)->post(route('editorial.articles.approve', $published));
        $this->post(route('editorial.articles.publish', $published));
        $this->post(route('editorial.articles.approve', $approved));

        $this->actingAs($journalist)
            ->get(route('editorial.articles.review-queue'))
            ->assertForbidden();
        $this->post(route('editorial.articles.start-review', $submitted))->assertForbidden();
        $this->post(route('editorial.articles.approve', $submitted))->assertForbidden();
        $this->post(route('editorial.articles.schedule', $approved), ['scheduled_for' => '2027-01-14T10:30'])->assertForbidden();
        $this->post(route('editorial.articles.archive', $published))->assertForbidden();
        $this->get(route('editorial.articles.history', $otherArticle))->assertForbidden();
        $this->assertSame('submitted', $submitted->refresh()->status);
        $this->assertSame('approved', $approved->refresh()->status);
        $this->assertSame('published', $published->refresh()->status);
    }

    public function test_scheduled_job_returns_changed_content_to_review_instead_of_publishing_it(): void
    {
        $this->travelTo(Carbon::parse('2027-01-14 07:59:00', 'UTC'));
        Cache::put('articles:cache-version', 1);
        $journalist = $this->createJournalist('stale-schedule');
        $editor = $this->createEditor();
        $article = $this->createArticle($journalist, 'stale-schedule-story', 'submitted');

        $this->actingAs($editor)->post(route('editorial.articles.approve', $article));
        $this->post(route('editorial.articles.schedule', $article), [
            'scheduled_for' => '2027-01-14T10:30',
        ]);
        DB::table('articles')->where('id', $article->id)->update(['content' => '<p>Unapproved change.</p>']);

        $this->travelTo(Carbon::parse('2027-01-14 09:30:00', 'UTC'));
        (new PublishScheduledArticle($article->id))->handle(
            app(PublicArticleCacheInvalidator::class),
            app(AuditLogger::class),
        );

        $article->refresh();
        $this->assertSame('submitted', $article->status);
        $this->assertNull($article->scheduled_at);
        $this->assertNull($article->approved_content_hash);
        $this->assertSame(4, Cache::get('articles:cache-version'));
        $this->assertSame(1, AuditLog::query()->where('action', 'article.schedule_cancelled')->where('auditable_id', $article->id)->count());
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();
    }

    public function test_public_routes_exclude_published_status_with_a_future_publication_timestamp(): void
    {
        $author = $this->createJournalist('future-public');
        $article = $this->createArticle($author, 'future-public-story');
        DB::table('articles')->where('id', $article->id)->update([
            'status' => 'published',
            'published_at' => now()->addMinute(),
        ]);

        $this->getJson('/api/v1/articles')->assertOk()->assertJsonMissing(['slug' => $article->slug]);
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee($article->title);
    }

    private function createArticle(User $author, string $slug, string $status = 'draft'): Article
    {
        $section = Section::firstOrCreate(
            ['slug' => 'workflow'],
            ['name' => ['fr' => 'Rédaction', 'ar' => 'تحرير']],
        );

        return Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'fr',
            'slug' => $slug,
            'title' => str($slug)->replace('-', ' ')->title()->toString(),
            'content' => '<p>Contenu éditorial.</p>',
            'status' => $status,
        ]);
    }

    private function createJournalist(string $suffix): User
    {
        $user = User::factory()->create(['email' => $suffix.'@example.test']);
        $role = Role::firstOrCreate(['name' => 'journalist'], ['label' => 'Journaliste']);

        foreach (['articles.create', 'articles.update', 'articles.submit'] as $permissionName) {
            $permission = Permission::firstOrCreate(['name' => $permissionName], ['label' => $permissionName]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->attach($role);

        return $user;
    }

    private function createEditor(): User
    {
        $user = User::factory()->create(['email' => fake()->unique()->safeEmail()]);
        $role = Role::firstOrCreate(['name' => 'editor-in-chief'], ['label' => 'Rédacteur en chef']);

        foreach (['articles.review', 'articles.publish', 'articles.delete'] as $permissionName) {
            $permission = Permission::firstOrCreate(['name' => $permissionName], ['label' => $permissionName]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->attach($role);

        return $user;
    }
}

<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ArticleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_can_read_published_articles_only(): void
    {
        $author = User::factory()->create();
        $section = Section::create(['slug' => 'news', 'name' => ['en' => 'News']]);
        $published = Article::create(['author_id' => $author->id, 'section_id' => $section->id, 'locale' => 'en', 'slug' => 'public-story', 'title' => 'Public story', 'content' => 'Body', 'status' => 'draft']);
        DB::table('articles')->where('id', $published->id)->update(['status' => 'published', 'published_at' => now()]);
        $published->refresh();
        $draft = Article::create(['author_id' => $author->id, 'section_id' => $section->id, 'locale' => 'en', 'slug' => 'private-story', 'title' => 'Private story', 'content' => 'Body', 'status' => 'draft']);
        $author->delete();

        $publicList = $this->getJson('/api/v1/articles')->assertOk()->assertJsonFragment(['slug' => $published->slug])->assertJsonMissing(['slug' => $draft->slug]);
        $this->assertSame(['id', 'name'], array_keys($publicList->json('data.0.author')));
        $publicArticle = $this->getJson('/api/v1/articles/'.$published->id)->assertOk();
        $this->assertSame(['id', 'name'], array_keys($publicArticle->json('data.author')));
        $this->assertSame($author->name, $publicArticle->json('data.author.name'));
        $this->getJson('/api/v1/articles/'.$draft->id)->assertNotFound();
    }

    public function test_journalist_can_create_and_submit_but_cannot_publish_without_permission(): void
    {
        $user = User::factory()->create();
        $section = Section::create(['slug' => 'desk', 'name' => ['en' => 'Desk']]);
        $role = Role::create(['name' => 'journalist', 'label' => 'Journalist']);
        $role->permissions()->attach(Permission::create(['name' => 'articles.create', 'label' => 'Create']));
        $role->permissions()->attach(Permission::create(['name' => 'articles.submit', 'label' => 'Submit']));
        $role->permissions()->attach(Permission::create(['name' => 'articles.update', 'label' => 'Update']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $created = $this->postJson('/api/v1/articles', ['section_id' => $section->id, 'locale' => 'en', 'title' => 'Draft item', 'content' => 'Article body']);
        $created->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = $created->json('data.id');
        $this->postJson('/api/v1/articles/'.$id.'/submit')->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->postJson('/api/v1/articles/'.$id.'/publish')->assertForbidden();
    }

    public function test_editor_in_chief_with_permission_can_publish(): void
    {
        $user = User::factory()->create();
        $section = Section::create(['slug' => 'desk', 'name' => ['en' => 'Desk']]);
        $article = Article::create(['author_id' => $user->id, 'section_id' => $section->id, 'locale' => 'en', 'slug' => 'ready', 'title' => 'Ready', 'content' => 'Body', 'status' => 'submitted']);
        $role = Role::create(['name' => 'editor-in-chief', 'label' => 'Editor in chief']);
        $role->permissions()->attach(Permission::create(['name' => 'articles.publish', 'label' => 'Publish']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/articles/'.$article->id.'/approve')->assertOk();
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_editor_can_request_corrections_and_reject(): void
    {
        $user = User::factory()->create();
        $section = Section::create(['slug' => 'desk', 'name' => ['en' => 'Desk']]);
        $correctionArticle = Article::create(['author_id' => $user->id, 'section_id' => $section->id, 'locale' => 'en', 'slug' => 'review-me', 'title' => 'Review me', 'content' => 'Body', 'status' => 'submitted']);
        $rejectedArticle = Article::create(['author_id' => $user->id, 'section_id' => $section->id, 'locale' => 'en', 'slug' => 'reject-me', 'title' => 'Reject me', 'content' => 'Body', 'status' => 'submitted']);
        $role = Role::create(['name' => 'chief', 'label' => 'Chief']);
        $role->permissions()->attach(Permission::create(['name' => 'articles.review', 'label' => 'Review']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/articles/'.$correctionArticle->id.'/request-corrections', ['reason' => 'Clarify source'])
            ->assertOk()
            ->assertJsonPath('data.status', 'corrections_requested');
        $this->postJson('/api/v1/articles/'.$rejectedArticle->id.'/reject', ['reason' => 'Not suitable'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
        $this->assertSame('corrections_requested', $correctionArticle->refresh()->status);
        $this->assertSame('rejected', $rejectedArticle->refresh()->status);
    }

    public function test_only_submitted_articles_can_be_approved_rejected_or_returned_for_corrections(): void
    {
        Cache::put('articles:cache-version', 9);
        $user = User::factory()->create();
        $section = Section::create(['slug' => 'workflow', 'name' => ['en' => 'Workflow']]);
        $draft = Article::create([
            'author_id' => $user->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'draft-review',
            'title' => 'Draft review',
            'content' => 'Body',
            'status' => 'draft',
        ]);
        $role = Role::create(['name' => 'editor-in-chief', 'label' => 'Editor in chief']);
        $role->permissions()->attach(Permission::create(['name' => 'articles.review', 'label' => 'Review']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/articles/'.$draft->id.'/approve')->assertUnprocessable();
        $this->postJson('/api/v1/articles/'.$draft->id.'/reject', ['reason' => 'Not ready'])->assertUnprocessable();
        $this->postJson('/api/v1/articles/'.$draft->id.'/request-corrections', ['reason' => 'Needs sources'])->assertUnprocessable();

        $this->assertSame('draft', $draft->refresh()->status);
        $this->assertNull($draft->approved_content_hash);
        $this->assertSame(9, Cache::get('articles:cache-version'));
    }

    public function test_editing_published_article_invalidates_public_list_and_detail_caches(): void
    {
        Cache::put('articles:cache-version', 1);
        $author = User::factory()->create();
        $editor = User::factory()->create();
        $section = Section::create(['slug' => 'cache-withdrawal', 'name' => ['en' => 'Cache withdrawal']]);
        $article = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'withdraw-cached-story',
            'title' => 'Published before revision',
            'content' => '<p>Approved content</p>',
            'status' => 'submitted',
        ]);
        $role = Role::create(['name' => 'editor-in-chief', 'label' => 'Editor in chief']);
        $role->permissions()->attach([
            Permission::create(['name' => 'articles.review', 'label' => 'Review'])->id,
            Permission::create(['name' => 'articles.publish', 'label' => 'Publish'])->id,
        ]);
        $editor->roles()->attach($role);
        Sanctum::actingAs($editor);

        $this->postJson('/api/v1/articles/'.$article->id.'/approve')->assertOk();
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertOk();
        $this->getJson('/api/v1/articles')->assertOk()->assertJsonFragment(['slug' => $article->slug]);
        $this->getJson('/api/v1/articles/'.$article->id)->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertSame(3, Cache::get('articles:cache-version'));

        $this->patchJson('/api/v1/articles/'.$article->id, ['content' => '<p>New unreviewed content</p>'])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.published_at', null);

        $this->assertSame('submitted', $article->refresh()->status);
        $this->assertNull($article->approved_content_hash);
        $this->assertSame(4, Cache::get('articles:cache-version'));
        $this->getJson('/api/v1/articles')->assertOk()->assertJsonMissing(['slug' => $article->slug]);
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();
    }

    public function test_changing_related_articles_on_a_published_story_returns_it_to_review(): void
    {
        Cache::put('articles:cache-version', 1);
        $author = User::factory()->create();
        $editor = User::factory()->create();
        $section = Section::create(['slug' => 'related-revision', 'name' => ['en' => 'Related revision']]);
        $published = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'published-related-story',
            'title' => 'Published related story',
            'content' => 'Body',
            'status' => 'draft',
        ]);
        $related = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'related-story',
            'title' => 'Related story',
            'content' => 'Related body',
            'status' => 'draft',
        ]);
        DB::table('articles')->where('id', $published->id)->update([
            'status' => 'published',
            'published_at' => now(),
        ]);
        $editorRole = Role::create(['name' => 'editor-in-chief', 'label' => 'Editor in chief']);
        $editor->roles()->attach($editorRole);
        Sanctum::actingAs($editor);

        $this->patchJson('/api/v1/articles/'.$published->id, ['related_article_ids' => [$related->id]])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.published_at', null);

        $this->assertSame([$related->id], $published->relatedArticles()->pluck('articles.id')->all());
        $this->assertSame(2, Cache::get('articles:cache-version'));
    }

    public function test_rejecting_and_requesting_corrections_advance_the_public_cache_version_after_save(): void
    {
        Cache::put('articles:cache-version', 1);
        $author = User::factory()->create();
        $reviewer = User::factory()->create();
        $section = Section::create(['slug' => 'review-cache', 'name' => ['en' => 'Review cache']]);
        $correctionArticle = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'correction-cache',
            'title' => 'Correction cache',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $rejectedArticle = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'rejection-cache',
            'title' => 'Rejection cache',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $role = Role::create(['name' => 'editor-in-chief', 'label' => 'Editor in chief']);
        $role->permissions()->attach(Permission::create(['name' => 'articles.review', 'label' => 'Review']));
        $reviewer->roles()->attach($role);
        Sanctum::actingAs($reviewer);

        $this->postJson('/api/v1/articles/'.$correctionArticle->id.'/request-corrections', ['reason' => 'Clarify the source'])
            ->assertOk()
            ->assertJsonPath('data.status', 'corrections_requested');
        $this->assertSame(2, Cache::get('articles:cache-version'));
        $this->assertSame('corrections_requested', $correctionArticle->refresh()->status);

        $this->postJson('/api/v1/articles/'.$rejectedArticle->id.'/reject', ['reason' => 'Not publishable'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
        $this->assertSame(3, Cache::get('articles:cache-version'));
        $this->assertSame('rejected', $rejectedArticle->refresh()->status);
    }

    public function test_publishing_invalidates_article_cache_only(): void
    {
        Cache::put('unrelated:sentinel', 'preserve');
        Cache::put('articles:cache-version', 1);
        $user = User::factory()->create();
        $section = Section::create(['slug' => 'desk', 'name' => ['en' => 'Desk']]);
        $article = Article::create(['author_id' => $user->id, 'section_id' => $section->id, 'locale' => 'en', 'slug' => 'cached', 'title' => 'Cached', 'content' => 'Body', 'status' => 'submitted']);
        $role = Role::create(['name' => 'editor-in-chief', 'label' => 'Editor in chief']);
        $role->permissions()->attach(Permission::create(['name' => 'articles.publish', 'label' => 'Publish']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/articles/'.$article->id.'/approve')->assertOk();
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertOk();
        $this->assertSame(3, Cache::get('articles:cache-version'));
        $this->assertSame('preserve', Cache::get('unrelated:sentinel'));
    }
}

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
        $article = Article::create(['author_id' => $user->id, 'section_id' => $section->id, 'locale' => 'en', 'slug' => 'review-me', 'title' => 'Review me', 'content' => 'Body', 'status' => 'submitted']);
        $role = Role::create(['name' => 'chief', 'label' => 'Chief']);
        $role->permissions()->attach(Permission::create(['name' => 'articles.review', 'label' => 'Review']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/articles/'.$article->id.'/request-corrections', ['reason' => 'Clarify source'])->assertOk()->assertJsonPath('data.status', 'corrections_requested');
        $this->postJson('/api/v1/articles/'.$article->id.'/reject', ['reason' => 'Not suitable'])->assertOk()->assertJsonPath('data.status', 'rejected');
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
        $this->assertSame(2, Cache::get('articles:cache-version'));
        $this->assertSame('preserve', Cache::get('unrelated:sentinel'));
    }
}

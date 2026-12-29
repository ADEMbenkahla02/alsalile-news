<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleVersion;
use App\Models\Media;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ArticleEditingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_journalist_can_create_complete_draft_and_server_removes_unsafe_html(): void
    {
        $journalist = $this->journalist();
        $section = Section::create(['slug' => 'culture', 'name' => ['fr' => 'Culture', 'ar' => 'ثقافة']]);
        $image = Media::create([
            'uploaded_by' => $journalist->id,
            'disk' => 'editorial-private',
            'path' => 'media/photo.png',
            'original_name' => 'photo.png',
            'mime_type' => 'image/png',
            'size_bytes' => 100,
        ]);
        $video = Media::create([
            'uploaded_by' => $journalist->id,
            'disk' => 'editorial-private',
            'path' => 'media/clip.mp4',
            'original_name' => 'clip.mp4',
            'mime_type' => 'video/mp4',
            'size_bytes' => 100,
        ]);
        Sanctum::actingAs($journalist);

        $response = $this->postJson('/api/v1/articles', [
            'section_id' => $section->id,
            'locale' => 'ar',
            'title' => 'عنوان عربي',
            'title_ar' => 'عنوان عربي',
            'subtitle' => 'عنوان فرعي',
            'summary' => 'ملخص',
            'byline' => 'مراسل',
            'content' => '<h2>عنوان</h2><p>نص <strong>مهم</strong></p><script>alert(1)</script><a href="javascript:alert(2)" onclick="alert(3)">رابط</a><table><tr><td>خلية</td></tr></table><img src="/editorial/media/'.$image->id.'/file" alt="صورة" onerror="alert(4)"><img src="/storage/media/photo.png" alt="مسار عام"><video src="/editorial/media/'.$video->id.'/file" controls></video><iframe src="https://www.youtube-nocookie.com/embed/video01" title="مشغل"></iframe><iframe src="https://youtube.com.evil.example/embed/attacker" title="Indésirable"></iframe>',
            'media_ids' => [$image->id, $video->id],
            'sources' => ['https://example.test/source', 'صحيفة محلية'],
            'keywords' => ['ثقافة', 'كتب'],
            'canonical_url' => 'https://example.test/articles/story',
            'seo_title' => 'عنوان محركات البحث',
            'seo_description' => 'وصف محركات البحث',
            'scheduled_at' => '2027-01-03 10:00:00',
        ]);
        $response->assertCreated()->assertJsonPath('data.status', 'draft');
        $article = Article::findOrFail($response->json('data.id'));

        $this->assertSame('عنوان عربي', $article->title_ar);
        $this->assertSame(['ثقافة', 'كتب'], $article->keywords);
        $this->assertSame(['https://example.test/source', 'صحيفة محلية'], $article->sources);
        $this->assertStringContainsString('<h2>', $article->content);
        $this->assertStringContainsString('<table>', $article->content);
        $this->assertStringContainsString('<img', $article->content);
        $this->assertStringContainsString('/editorial/media/1/file', $article->content);
        $this->assertStringNotContainsString('/storage/media/photo.png', $article->content);
        $this->assertStringContainsString('<video', $article->content);
        $this->assertStringContainsString('<iframe', $article->content);
        $this->assertStringContainsString('sandbox="allow-scripts allow-same-origin allow-presentation"', $article->content);
        $this->assertStringNotContainsString('youtube.com.evil.example', $article->content);
        $this->assertStringNotContainsString('<script', $article->content);
        $this->assertStringNotContainsString('onclick', $article->content);
        $this->assertStringNotContainsString('onerror', $article->content);
        $this->assertStringNotContainsString('javascript:', $article->content);
        $this->assertDatabaseHas('article_versions', ['article_id' => $article->id, 'version_number' => 1]);
        $this->getJson('/api/v1/articles')->assertOk()->assertJsonMissing(['title' => 'عنوان عربي']);
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();
    }

    public function test_editor_can_update_article_and_restore_its_first_version(): void
    {
        $journalist = $this->journalist();
        $section = Section::create(['slug' => 'books', 'name' => ['fr' => 'Livres', 'ar' => 'كتب']]);
        $category = $section->categories()->create([
            'slug' => 'novels',
            'name' => ['fr' => 'Romans', 'ar' => 'روايات'],
        ]);
        $relatedArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'related-novel-story',
            'title' => 'Article connexe',
            'content' => '<p>Article public connexe.</p>',
        ]);
        Sanctum::actingAs($journalist);
        $created = $this->postJson('/api/v1/articles', [
            'section_id' => $section->id,
            'category_id' => $category->id,
            'locale' => 'ar',
            'title' => 'النسخة الأولى',
            'title_ar' => 'العنوان الأول',
            'subtitle' => 'العنوان الفرعي الأول',
            'summary' => 'الملخص الأول',
            'byline' => 'المراسل الأول',
            'content' => '<p>النص الأول</p>',
            'sources' => ['https://example.test/first-source'],
            'keywords' => ['الكلمة الأولى'],
            'canonical_url' => 'https://example.test/first-article',
            'seo_title' => 'عنوان البحث الأول',
            'seo_description' => 'وصف البحث الأول',
            'scheduled_at' => '2027-01-03 10:00:00',
            'related_article_ids' => [$relatedArticle->id],
        ])->assertCreated();
        $article = Article::findOrFail($created->json('data.id'));
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();

        $this->patchJson('/api/v1/articles/'.$article->id, [
            'title' => 'النسخة الثانية',
            'title_ar' => 'العنوان الثاني',
            'subtitle' => 'العنوان الفرعي الثاني',
            'summary' => 'الملخص الثاني',
            'byline' => 'المراسل الثاني',
            'content' => '<p>النص الثاني</p>',
            'sources' => ['https://example.test/second-source'],
            'keywords' => ['الكلمة الثانية'],
            'canonical_url' => 'https://example.test/second-article',
            'seo_title' => 'عنوان البحث الثاني',
            'seo_description' => 'وصف البحث الثاني',
            'scheduled_at' => '2027-02-04 11:30:00',
            'related_article_ids' => [],
            'change_note' => 'تصحيح العنوان',
        ])->assertOk()->assertJsonPath('data.title', 'النسخة الثانية');

        $this->getJson('/api/v1/articles/'.$article->id.'/versions')
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $firstVersion = ArticleVersion::query()->where('article_id', $article->id)->where('version_number', 1)->firstOrFail();
        $secondVersion = ArticleVersion::query()->where('article_id', $article->id)->where('version_number', 2)->firstOrFail();
        $this->assertSame('العنوان الأول', $firstVersion->snapshot['attributes']['title_ar']);
        $this->assertSame('https://example.test/first-article', $firstVersion->snapshot['attributes']['canonical_url']);
        $this->assertSame([$relatedArticle->id], $firstVersion->snapshot['related_article_ids']);
        $this->assertSame('النسخة الثانية', $secondVersion->snapshot['attributes']['title']);
        $this->assertSame([], $secondVersion->snapshot['related_article_ids']);
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();

        $this->postJson('/api/v1/articles/'.$article->id.'/versions/'.$firstVersion->id.'/restore')
            ->assertCreated()
            ->assertJsonPath('data.title', 'النسخة الأولى')
            ->assertJsonPath('data.title_ar', 'العنوان الأول')
            ->assertJsonPath('data.summary', 'الملخص الأول')
            ->assertJsonPath('data.canonical_url', 'https://example.test/first-article')
            ->assertJsonPath('data.status', 'draft');

        $restoredArticle = $article->refresh();
        $this->assertSame('<p>النص الأول</p>', $restoredArticle->content);
        $this->assertSame('https://example.test/first-article', $restoredArticle->canonical_url);
        $this->assertSame([$relatedArticle->id], $restoredArticle->relatedArticles()->pluck('articles.id')->all());
        $this->assertDatabaseHas('article_versions', ['article_id' => $article->id, 'version_number' => 3]);
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();
    }

    public function test_journalist_cannot_read_or_restore_another_journalists_draft_versions(): void
    {
        $owner = $this->journalist('owner');
        $otherJournalist = $this->journalist('other');
        $section = Section::create(['slug' => 'news', 'name' => ['fr' => 'Actualités', 'ar' => 'أخبار']]);
        $article = Article::create([
            'author_id' => $owner->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'private-draft',
            'title' => 'Brouillon privé',
            'content' => '<p>Privé</p>',
            'status' => 'draft',
        ]);
        $version = $article->versions()->create([
            'user_id' => $owner->id,
            'version_number' => 1,
            'snapshot' => ['attributes' => ['title' => 'Brouillon privé', 'content' => '<p>Privé</p>']],
        ]);
        Sanctum::actingAs($otherJournalist);

        $this->getJson('/api/v1/articles/'.$article->id.'/management')->assertForbidden();
        $this->getJson('/api/v1/articles/'.$article->id.'/versions')->assertForbidden();
        $this->postJson('/api/v1/articles/'.$article->id.'/versions/'.$version->id.'/restore')->assertForbidden();
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();
    }

    public function test_related_draft_articles_are_not_returned_from_public_article_routes(): void
    {
        $author = User::factory()->create();
        $section = Section::create(['slug' => 'reports', 'name' => ['fr' => 'Reportages', 'ar' => 'تقارير']]);
        $published = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'published-story',
            'title' => 'Article publié',
            'content' => '<p>Public</p>',
            'status' => 'draft',
        ]);
        $privateDraft = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'related-private-draft',
            'title' => 'Titre secret brouillon',
            'content' => '<p>Privé</p>',
            'status' => 'draft',
        ]);
        DB::table('articles')->where('id', $published->id)->update(['status' => 'published', 'published_at' => now()]);
        $published->relatedArticles()->attach($privateDraft->id);

        $this->getJson('/api/v1/articles/'.$published->id)
            ->assertOk()
            ->assertJsonMissing(['title' => 'Titre secret brouillon']);
    }

    public function test_restoring_published_content_returns_it_to_private_review(): void
    {
        $editor = User::factory()->create();
        $editorRole = Role::create(['name' => 'editor-in-chief', 'label' => 'Rédacteur en chef']);
        $editor->roles()->attach($editorRole);
        $section = Section::create(['slug' => 'archive', 'name' => ['fr' => 'Archives', 'ar' => 'أرشيف']]);
        $article = Article::create([
            'author_id' => $editor->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'published-before-restore',
            'title' => 'Version publiée',
            'content' => '<p>Version publique</p>',
        ]);
        $version = $article->versions()->create([
            'user_id' => $editor->id,
            'version_number' => 1,
            'snapshot' => [
                'attributes' => [
                    'title' => 'Version initiale',
                    'title_ar' => null,
                    'subtitle' => null,
                    'summary' => null,
                    'byline' => null,
                    'content' => '<p>Version initiale</p>',
                    'section_id' => $section->id,
                    'category_id' => null,
                    'locale' => 'ar',
                    'sources' => null,
                    'keywords' => null,
                    'seo_title' => null,
                    'seo_description' => null,
                    'canonical_url' => null,
                    'scheduled_at' => null,
                    'published_at' => null,
                ],
                'related_article_ids' => [],
                'media_ids' => [],
                'tag_ids' => [],
            ],
        ]);
        DB::table('articles')->where('id', $article->id)->update([
            'status' => 'published',
            'published_at' => now(),
        ]);
        Sanctum::actingAs($editor);

        $this->postJson('/api/v1/articles/'.$article->id.'/versions/'.$version->id.'/restore')
            ->assertCreated()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.published_at', null);
        $this->getJson('/api/v1/articles/'.$article->id)->assertNotFound();
        $this->assertSame('submitted', $article->refresh()->status);
    }

    public function test_invalid_cross_section_category_and_unsafe_canonical_url_are_rejected(): void
    {
        $journalist = $this->journalist();
        $firstSection = Section::create(['slug' => 'first', 'name' => ['fr' => 'Première', 'ar' => 'الأول']]);
        $secondSection = Section::create(['slug' => 'second', 'name' => ['fr' => 'Deuxième', 'ar' => 'الثاني']]);
        $category = $secondSection->categories()->create(['slug' => 'second-child', 'name' => ['fr' => 'Sous-rubrique', 'ar' => 'فرعي']]);
        Sanctum::actingAs($journalist);

        $this->postJson('/api/v1/articles', [
            'section_id' => $firstSection->id,
            'category_id' => $category->id,
            'locale' => 'ar',
            'title' => 'Article invalide',
            'content' => 'Texte',
        ])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->postJson('/api/v1/articles', [
            'section_id' => $firstSection->id,
            'locale' => 'ar',
            'title' => 'URL dangereuse',
            'content' => 'Texte',
            'canonical_url' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors('canonical_url');
    }

    private function journalist(string $suffix = 'writer'): User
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
}

<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Media;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArticleEditorWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_editorial_login_and_journalist_can_save_a_private_draft(): void
    {
        $this->get('/editorial/articles')->assertRedirect(route('editorial.login'));
        $this->get('/login')->assertOk()->assertSee('Connexion à l’espace éditorial');
        $journalist = $this->journalist();
        $section = Section::create(['slug' => 'news', 'name' => ['fr' => 'Actualités', 'ar' => 'أخبار']]);
        $this->post('/editorial/login', ['email' => $journalist->email, 'password' => 'password'])
            ->assertRedirect(route('editorial.articles.index'));
        $this->assertAuthenticatedAs($journalist);
        $this->get(route('editorial.dashboard'))->assertOk()->assertSee('Tableau de bord éditorial');
        $this->get('/editorial/articles')->assertOk()->assertSee('Articles');
        $this->get(route('editorial.articles.create'))
            ->assertOk()
            ->assertSee('aria-label="Mise en forme du contenu"', false)
            ->assertSee('data-insert="table"', false)
            ->assertSee('data-insert="embed"', false)
            ->assertSee('lang="ar" dir="rtl"', false);

        $this->post('/editorial/articles', [
            'locale' => 'ar',
            'section_id' => $section->id,
            'title' => 'مقال جديد',
            'title_ar' => 'مقال جديد',
            'content' => '<p>محتوى</p><script>alert(1)</script>',
            'sources' => ['Source'],
            'keywords' => ['مقال'],
        ])->assertRedirect();
        $article = Article::query()->where('title', 'مقال جديد')->firstOrFail();

        $this->assertSame('<p>محتوى</p>', $article->content);
        $this->assertDatabaseHas('article_versions', ['article_id' => $article->id, 'version_number' => 1]);
        $this->get('/api/v1/articles/'.$article->id)->assertNotFound();
        $this->get(route('editorial.articles.preview', $article))
            ->assertOk()
            ->assertSee('Aperçu privé')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_editor_in_chief_can_create_a_draft_without_a_publication_date_field(): void
    {
        $editor = User::factory()->create();
        $role = Role::create(['name' => 'editor-in-chief', 'label' => 'Rédacteur en chef']);
        $permission = Permission::create(['name' => 'articles.create', 'label' => 'Créer un article']);
        $role->permissions()->attach($permission);
        $editor->roles()->attach($role);
        $section = Section::create(['slug' => 'chief-create', 'name' => ['fr' => 'Rédaction', 'ar' => 'تحرير']]);
        $this->actingAs($editor);

        $this->get(route('editorial.articles.create'))
            ->assertOk()
            ->assertDontSee('name="published_at"', false);
        $this->post(route('editorial.articles.store'), [
            'locale' => 'fr',
            'section_id' => $section->id,
            'title' => 'Brouillon du rédacteur en chef',
            'content' => '<p>Contenu de test.</p>',
        ])->assertRedirect();

        $article = Article::query()->where('title', 'Brouillon du rédacteur en chef')->firstOrFail();
        $this->assertSame('draft', $article->status);
    }

    public function test_dashboard_only_counts_and_lists_the_journalists_own_articles(): void
    {
        $journalist = $this->journalist('dashboard');
        $otherJournalist = $this->journalist('other-dashboard');
        $section = Section::create(['slug' => 'dashboard', 'name' => ['fr' => 'Actualités', 'ar' => 'أخبار']]);
        Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'dashboard-own-draft',
            'title' => 'Mon brouillon',
            'content' => '<p>Privé</p>',
            'status' => 'draft',
        ]);
        Article::create([
            'author_id' => $otherJournalist->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'dashboard-other-draft',
            'title' => 'Brouillon privé d’un autre',
            'content' => '<p>Privé</p>',
            'status' => 'draft',
        ]);

        $this->actingAs($journalist)
            ->get(route('editorial.dashboard'))
            ->assertOk()
            ->assertSee('Mon brouillon')
            ->assertDontSee('Brouillon privé d’un autre')
            ->assertViewHas('statusCounts', fn ($counts): bool => $counts->get('draft') === 1);
    }

    public function test_inactive_journalist_cannot_start_an_editorial_session(): void
    {
        $journalist = $this->journalist('inactive');
        $journalist->update(['is_active' => false]);

        $this->post('/editorial/login', ['email' => $journalist->email, 'password' => 'password'])
            ->assertRedirect()
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_article_list_search_and_status_filters_are_limited_to_the_journalists_own_records(): void
    {
        $journalist = $this->journalist('search');
        $otherJournalist = $this->journalist('other-search');
        $section = Section::create(['slug' => 'search', 'name' => ['fr' => 'Recherche', 'ar' => 'بحث']]);

        Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'radio-local',
            'title' => 'Radio locale',
            'content' => '<p>Actualité</p>',
            'status' => 'draft',
        ]);
        Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'radio-submitted',
            'title' => 'Radio soumise',
            'content' => '<p>En revue</p>',
            'status' => 'submitted',
        ]);
        Article::create([
            'author_id' => $otherJournalist->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'radio-other-author',
            'title' => 'Radio autre journaliste',
            'content' => '<p>Privé</p>',
            'status' => 'draft',
        ]);

        $this->actingAs($journalist)
            ->get('/editorial/articles?search=Radio&status=draft')
            ->assertOk()
            ->assertSee('Radio locale')
            ->assertDontSee('Radio soumise')
            ->assertDontSee('Radio autre journaliste');
    }

    public function test_journalist_cannot_open_another_authors_private_editorial_preview(): void
    {
        $author = $this->journalist('author');
        $otherJournalist = $this->journalist('reader');
        $section = Section::create(['slug' => 'private', 'name' => ['fr' => 'Privé', 'ar' => 'خاص']]);
        $article = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'private',
            'title' => 'Brouillon privé',
            'content' => '<p>Privé</p>',
        ]);

        $this->actingAs($otherJournalist)
            ->get(route('editorial.articles.preview', $article))
            ->assertForbidden();
    }

    public function test_journalist_can_upload_and_edit_media_metadata_in_the_french_mediatheque(): void
    {
        $disk = config('filesystems.media_disk');
        Storage::fake($disk);
        $journalist = $this->journalist('media');
        $mediaRole = $journalist->roles()->first();
        foreach (['media.read', 'media.create', 'media.update'] as $permissionName) {
            $permission = Permission::firstOrCreate(['name' => $permissionName], ['label' => $permissionName]);
            $mediaRole->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $this->actingAs($journalist);
        $this->get(route('editorial.media.index'))->assertOk()->assertSee('Médiathèque');

        $this->post(route('editorial.media.store'), [
            'file' => UploadedFile::fake()->createWithContent(
                'cover.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l/QAAAAASUVORK5CYII=', true),
            ),
            'alt_text' => 'Photo de couverture',
            'caption' => 'Légende initiale',
            'credit' => 'Agence',
        ])->assertRedirect(route('editorial.media.index'));
        $media = Media::query()->firstOrFail();
        $this->assertSame('editorial-private', $media->disk);
        Storage::disk($disk)->assertExists($media->path);

        $this->patch(route('editorial.media.update', $media), [
            'alt_text' => 'Photo décrite',
            'caption' => 'Légende actualisée',
            'credit' => 'Photographe',
        ])->assertRedirect(route('editorial.media.index'));
        $this->assertSame('Photographe', $media->refresh()->credit);
    }

    public function test_editor_in_chief_can_approve_reject_request_corrections_and_publish_from_the_workspace(): void
    {
        $editor = User::factory()->create();
        $role = Role::create(['name' => 'editor-in-chief', 'label' => 'Rédacteur en chef']);
        $role->permissions()->attach([
            Permission::create(['name' => 'articles.review', 'label' => 'Review'])->id,
            Permission::create(['name' => 'articles.publish', 'label' => 'Publish'])->id,
        ]);
        $editor->roles()->attach($role);
        $section = Section::create(['slug' => 'web-review', 'name' => ['fr' => 'Relecture', 'ar' => 'مراجعة']]);
        $submitted = Article::create([
            'author_id' => $editor->id,
            'section_id' => $section->id,
            'locale' => 'fr',
            'slug' => 'web-approved',
            'title' => 'Article soumis',
            'content' => '<p>Contenu soumis</p>',
            'status' => 'submitted',
        ]);
        $forCorrections = Article::create([
            'author_id' => $editor->id,
            'section_id' => $section->id,
            'locale' => 'fr',
            'slug' => 'web-corrections',
            'title' => 'Corrections nécessaires',
            'content' => '<p>Contenu</p>',
            'status' => 'submitted',
        ]);
        $forRejection = Article::create([
            'author_id' => $editor->id,
            'section_id' => $section->id,
            'locale' => 'fr',
            'slug' => 'web-rejected',
            'title' => 'Article rejeté',
            'content' => '<p>Contenu</p>',
            'status' => 'submitted',
        ]);
        $this->actingAs($editor);

        $this->get(route('editorial.articles.edit', $submitted))
            ->assertOk()
            ->assertSee('Approuver')
            ->assertSee('Demander des corrections')
            ->assertSee('Rejeter');
        $this->post(route('editorial.articles.approve', $submitted))
            ->assertRedirect(route('editorial.articles.edit', $submitted));
        $this->assertSame('approved', $submitted->refresh()->status);
        $this->assertNotNull($submitted->approved_content_hash);
        $this->post(route('editorial.articles.publish', $submitted))
            ->assertRedirect(route('editorial.articles.edit', $submitted));
        $this->assertSame('published', $submitted->refresh()->status);
        $this->getJson('/api/v1/articles')->assertOk()->assertJsonFragment(['slug' => $submitted->slug]);

        $this->post(route('editorial.articles.request-corrections', $forCorrections), ['reason' => 'Ajouter la source'])
            ->assertRedirect(route('editorial.articles.edit', $forCorrections));
        $this->assertSame('corrections_requested', $forCorrections->refresh()->status);
        $this->post(route('editorial.articles.reject', $forRejection), ['reason' => 'Hors ligne éditoriale'])
            ->assertRedirect(route('editorial.articles.edit', $forRejection));
        $this->assertSame('rejected', $forRejection->refresh()->status);
    }

    public function test_journalist_cannot_review_an_article_from_the_workspace(): void
    {
        $journalist = $this->journalist('review-denied');
        $section = Section::create(['slug' => 'review-denied', 'name' => ['fr' => 'Relecture', 'ar' => 'مراجعة']]);
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'fr',
            'slug' => 'journalist-review-denied',
            'title' => 'Article soumis',
            'content' => 'Contenu',
            'status' => 'submitted',
        ]);

        $this->actingAs($journalist)
            ->post(route('editorial.articles.approve', $article))
            ->assertForbidden();
        $this->assertSame('submitted', $article->refresh()->status);
    }

    public function test_article_preview_renders_attached_video_with_a_video_player(): void
    {
        $journalist = $this->journalist('video-preview');
        $section = Section::create(['slug' => 'video-preview', 'name' => ['fr' => 'Vidéo', 'ar' => 'فيديو']]);
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'ar',
            'slug' => 'video-preview-story',
            'title' => 'قصة فيديو',
            'content' => '<p>نص</p>',
        ]);
        $media = Media::create([
            'uploaded_by' => $journalist->id,
            'disk' => 'editorial-private',
            'path' => 'media/preview.mp4',
            'original_name' => 'preview.mp4',
            'mime_type' => 'video/mp4',
            'size_bytes' => 24,
            'alt_text' => 'Vidéo de démonstration',
        ]);
        $article->media()->attach($media->id);

        $this->actingAs($journalist)
            ->get(route('editorial.articles.preview', $article))
            ->assertOk()
            ->assertSee('<video', false)
            ->assertSee(route('editorial.media.file', $media), false)
            ->assertSee('dir="rtl"', false);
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

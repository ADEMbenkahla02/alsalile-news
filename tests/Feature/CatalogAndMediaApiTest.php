<?php

namespace Tests\Feature;

use App\Jobs\ProcessMediaUpload;
use App\Models\Article;
use App\Models\Competition;
use App\Models\Media;
use App\Models\NewspaperEdition;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Season;
use App\Models\Section;
use App\Models\Sport;
use App\Models\SportsMatch;
use App\Models\Standing;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogAndMediaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_upload_requires_permission_and_stores_file(): void
    {
        $disk = config('filesystems.media_disk');
        Storage::fake($disk);
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('cover.png', 20, 'image/png')])->assertForbidden();
        $role = Role::create(['name' => 'journalist', 'label' => 'Journalist']);
        $role->permissions()->attach([
            Permission::create(['name' => 'media.create', 'label' => 'Upload'])->id,
            Permission::create(['name' => 'media.read', 'label' => 'Read'])->id,
            Permission::create(['name' => 'media.update', 'label' => 'Update'])->id,
        ]);
        $user->roles()->attach($role);
        $response = $this->postJson('/api/v1/media', ['file' => $this->pngFile(), 'alt_text' => 'Cover', 'caption' => 'Légende', 'credit' => 'Agence']);
        $response->assertCreated();
        $media = Media::findOrFail($response->json('data.id'));
        $this->assertSame('editorial-private', $media->disk);
        Storage::disk($disk)->assertExists($media->path);
        $this->assertSame('Agence', $media->credit);
        if (function_exists('imagewebp')) {
            $this->assertNotNull($media->webp_path);
            Storage::disk($disk)->assertExists($media->webp_path);
        }

        if (function_exists('imageavif')) {
            $this->assertNotNull($media->avif_path);
            Storage::disk($disk)->assertExists($media->avif_path);
        }

        $this->patchJson('/api/v1/media/'.$media->id, ['alt_text' => 'Nouvelle description', 'caption' => 'Nouvelle légende', 'credit' => 'Photographe'])
            ->assertOk()
            ->assertJsonPath('data.alt_text', 'Nouvelle description')
            ->assertJsonPath('data.credit', 'Photographe');
        $media->update(['size_bytes' => 1]);
        ProcessMediaUpload::dispatchSync($media->id);
        $this->assertSame(Storage::disk($disk)->size($media->path), $media->refresh()->size_bytes);
    }

    public function test_media_upload_rejects_unsupported_mime_and_oversized_files(): void
    {
        Storage::fake(config('filesystems.media_disk'));
        $user = User::factory()->create();
        $role = Role::create(['name' => 'media-editor', 'label' => 'Media editor']);
        $role->permissions()->attach(Permission::create(['name' => 'media.create', 'label' => 'Upload']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('script.txt', 10, 'text/plain')])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->createWithContent('fake.png', 'plain text pretending to be an image')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
        $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('large.pdf', 20481, 'application/pdf')])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_video_upload_is_stored_as_media(): void
    {
        $disk = config('filesystems.media_disk');
        Storage::fake($disk);
        $user = User::factory()->create();
        $role = Role::create(['name' => 'media-editor', 'label' => 'Media editor']);
        $role->permissions()->attach(Permission::create(['name' => 'media.create', 'label' => 'Upload']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);

        $video = pack('N', 24).'ftypisom'.pack('N', 512).'isomiso2';
        $response = $this->postJson('/api/v1/media', [
            'file' => UploadedFile::fake()->createWithContent('clip.mp4', $video),
        ]);

        $response->assertCreated();
        $media = Media::findOrFail($response->json('data.id'));
        $this->assertSame('video/mp4', $media->mime_type);
        Storage::disk($disk)->assertExists($media->path);
    }

    public function test_media_upload_rejects_images_above_the_dimension_limit(): void
    {
        Storage::fake(config('filesystems.media_disk'));
        $user = User::factory()->create();
        $role = Role::create(['name' => 'media-editor', 'label' => 'Media editor']);
        $role->permissions()->attach(Permission::create(['name' => 'media.create', 'label' => 'Upload']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l/QAAAAASUVORK5CYII=', true);
        $oversizedImage = substr_replace($png, pack('N', 10001), 16, 4);

        $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->createWithContent('oversized.png', $oversizedImage)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_media_processing_preserves_the_original_and_stores_only_successful_webp_and_avif_derivatives(): void
    {
        $disk = config('filesystems.media_disk');
        Storage::fake($disk);
        $original = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=', true);
        Storage::disk($disk)->put('media/original.png', $original);
        $user = User::factory()->create();
        $media = Media::create([
            'uploaded_by' => $user->id,
            'disk' => $disk,
            'path' => 'media/original.png',
            'original_name' => 'original.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($original),
        ]);

        ProcessMediaUpload::dispatchSync($media->id);

        $processedMedia = $media->refresh();
        $this->assertSame($original, Storage::disk($disk)->get('media/original.png'));
        if (function_exists('imagewebp')) {
            $this->assertSame('media/original.webp', $processedMedia->webp_path);
            Storage::disk($disk)->assertExists($processedMedia->webp_path);
            $webpImage = getimagesizefromstring(Storage::disk($disk)->get($processedMedia->webp_path));
            $this->assertIsArray($webpImage);
            $this->assertSame('image/webp', image_type_to_mime_type($webpImage[2]));
        } else {
            $this->assertNull($processedMedia->webp_path);
        }

        if (function_exists('imageavif')) {
            $this->assertSame('media/original.avif', $processedMedia->avif_path);
            Storage::disk($disk)->assertExists($processedMedia->avif_path);
            $avifImage = getimagesizefromstring(Storage::disk($disk)->get($processedMedia->avif_path));
            $this->assertIsArray($avifImage);
            $this->assertSame('image/avif', image_type_to_mime_type($avifImage[2]));
        } else {
            $this->assertNull($processedMedia->avif_path);
        }
    }

    public function test_public_media_response_uses_allowlisted_metadata_and_only_serves_published_article_attachments(): void
    {
        $disk = config('filesystems.media_disk');
        Storage::fake($disk);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l/QAAAAASUVORK5CYII=', true);
        Storage::disk($disk)->put('media/public-cover.png', $png);
        Storage::disk($disk)->put('media/private-cover.png', $png);
        $author = User::factory()->create();
        $section = Section::create(['slug' => 'public-media', 'name' => ['fr' => 'Médias', 'ar' => 'وسائط']]);
        $published = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'fr',
            'slug' => 'published-with-media',
            'title' => 'Article publié avec média',
            'content' => '<p>Photo</p>',
        ]);
        $publishedMedia = Media::create([
            'uploaded_by' => $author->id,
            'disk' => $disk,
            'path' => 'media/public-cover.png',
            'original_name' => 'private-name.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($png),
            'width' => 1,
            'height' => 1,
            'alt_text' => 'Photo publique',
            'caption' => 'Légende',
            'credit' => 'Photographe',
        ]);
        $published->media()->attach($publishedMedia->id);
        DB::table('articles')->where('id', $published->id)->update(['status' => 'published', 'published_at' => now()]);
        $published->content = '<img src="'.route('editorial.media.file', $publishedMedia).'" alt="Photo">';
        DB::table('articles')->where('id', $published->id)->update(['content' => $published->content]);

        $draft = Article::create([
            'author_id' => $author->id,
            'section_id' => $section->id,
            'locale' => 'fr',
            'slug' => 'draft-with-media',
            'title' => 'Brouillon avec média',
            'content' => '<p>Privé</p>',
        ]);
        $privateMedia = Media::create([
            'uploaded_by' => $author->id,
            'disk' => $disk,
            'path' => 'media/private-cover.png',
            'original_name' => 'private-cover.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($png),
        ]);
        $draft->media()->attach($privateMedia->id);

        $publicResponse = $this->getJson('/api/v1/articles/'.$published->id)->assertOk();
        $mediaPayload = $publicResponse->json('data.media.0');
        $this->assertSame(['url', 'mime_type', 'width', 'height', 'alt_text', 'caption', 'credit'], array_keys($mediaPayload));
        $this->assertSame('Photo publique', $mediaPayload['alt_text']);
        $this->assertStringContainsString('/api/v1/articles/'.$published->id.'/media/'.$publishedMedia->id, $mediaPayload['url']);
        $this->assertStringContainsString($mediaPayload['url'], $publicResponse->json('data.content'));
        $this->assertStringNotContainsString('private-name.png', $publicResponse->getContent());
        $this->assertStringNotContainsString('editorial-private', $publicResponse->getContent());
        $this->get($mediaPayload['url'])->assertOk()->assertStreamed()->assertStreamedContent($png);
        $this->get('/api/v1/articles/'.$draft->id.'/media/'.$privateMedia->id)->assertNotFound();
    }

    public function test_editorial_private_media_stream_is_restricted_to_the_owner_or_editor_in_chief(): void
    {
        $disk = config('filesystems.media_disk');
        Storage::fake($disk);
        $owner = User::factory()->create();
        $otherJournalist = User::factory()->create();
        $role = Role::create(['name' => 'journalist', 'label' => 'Journalist']);
        $role->permissions()->attach(Permission::create(['name' => 'media.read', 'label' => 'Read']));
        $owner->roles()->attach($role);
        $otherJournalist->roles()->attach($role);
        $content = 'private media bytes';
        Storage::disk($disk)->put('media/owned.png', $content);
        $media = Media::create([
            'uploaded_by' => $owner->id,
            'disk' => $disk,
            'path' => 'media/owned.png',
            'original_name' => 'owned.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($content),
        ]);

        $this->actingAs($otherJournalist)
            ->get(route('editorial.media.file', $media))
            ->assertForbidden();
        $this->actingAs($owner)
            ->get(route('editorial.media.file', $media))
            ->assertOk()
            ->assertStreamed()
            ->assertStreamedContent($content);
    }

    public function test_journalist_cannot_change_another_users_media_metadata(): void
    {
        $owner = User::factory()->create();
        $otherJournalist = User::factory()->create();
        $role = Role::create(['name' => 'journalist', 'label' => 'Journalist']);
        $role->permissions()->attach(Permission::create(['name' => 'media.update', 'label' => 'Update']));
        $otherJournalist->roles()->attach($role);
        $media = Media::create([
            'uploaded_by' => $owner->id,
            'disk' => 'public',
            'path' => 'media/owned.png',
            'original_name' => 'owned.png',
            'mime_type' => 'image/png',
            'size_bytes' => 12,
        ]);
        Sanctum::actingAs($otherJournalist);

        $this->patchJson('/api/v1/media/'.$media->id, ['credit' => 'Intrusion'])->assertForbidden();
        $this->assertNull($media->refresh()->credit);
    }

    public function test_public_edition_and_sports_catalogues_are_returned(): void
    {
        NewspaperEdition::create(['edition_number' => 1, 'title' => 'Daily', 'edition_date' => '2026-12-24', 'pdf_path' => 'editions/daily.pdf', 'status' => 'published']);
        $sport = Sport::create(['name' => 'Football', 'slug' => 'football']);
        $competition = Competition::create(['sport_id' => $sport->id, 'name' => 'League', 'slug' => 'league']);
        $season = Season::create(['competition_id' => $competition->id, 'name' => '2026']);
        $home = Team::create(['name' => 'Home', 'slug' => 'home']);
        $away = Team::create(['name' => 'Away', 'slug' => 'away']);
        $season->teams()->attach([$home->id, $away->id]);
        SportsMatch::create(['season_id' => $season->id, 'home_team_id' => $home->id, 'away_team_id' => $away->id, 'scheduled_at' => now(), 'status' => 'finished', 'home_score' => 2, 'away_score' => 1]);
        Standing::create(['season_id' => $season->id, 'team_id' => $home->id, 'played' => 1, 'won' => 1, 'points' => 3]);
        $this->getJson('/api/v1/editions')->assertOk()->assertJsonFragment(['title' => 'Daily']);
        $this->getJson('/api/v1/sports')->assertOk()->assertJsonFragment(['slug' => 'football']);
        $this->getJson('/api/v1/competitions')->assertOk()->assertJsonFragment(['slug' => 'league']);
        $this->getJson('/api/v1/matches')->assertOk()->assertJsonFragment(['home_score' => 2]);
        $this->getJson('/api/v1/standings')->assertOk()->assertJsonFragment(['points' => 3]);
    }

    public function test_sqlite_foreign_keys_are_enabled_and_reject_orphan_rows(): void
    {
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->expectException(QueryException::class);
        DB::table('categories')->insert(['section_id' => 99999, 'slug' => 'orphan', 'name' => json_encode(['en' => 'Orphan']), 'is_active' => true]);
    }

    private function pngFile(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'cover.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=', true),
        );
    }
}

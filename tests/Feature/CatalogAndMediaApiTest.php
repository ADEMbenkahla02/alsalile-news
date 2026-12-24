<?php

namespace Tests\Feature;

use App\Jobs\ProcessMediaUpload;
use App\Models\Competition;
use App\Models\Media;
use App\Models\NewspaperEdition;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Season;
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
        Storage::fake('public');
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('cover.png', 20, 'image/png')])->assertForbidden();
        $role = Role::create(['name' => 'journalist', 'label' => 'Journalist']);
        $role->permissions()->attach(Permission::create(['name' => 'media.create', 'label' => 'Upload']));
        $user->roles()->attach($role);
        $response = $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('cover.png', 20, 'image/png'), 'alt_text' => 'Cover']);
        $response->assertCreated();
        $media = Media::findOrFail($response->json('data.id'));
        Storage::disk('public')->assertExists($media->path);
        $media->update(['size_bytes' => 1]);
        ProcessMediaUpload::dispatchSync($media->id);
        $this->assertSame(Storage::disk('public')->size($media->path), $media->refresh()->size_bytes);
    }

    public function test_media_upload_rejects_unsupported_mime_and_oversized_files(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $role = Role::create(['name' => 'media-editor', 'label' => 'Media editor']);
        $role->permissions()->attach(Permission::create(['name' => 'media.create', 'label' => 'Upload']));
        $user->roles()->attach($role);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('script.txt', 10, 'text/plain')])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('large.pdf', 20481, 'application/pdf')])->assertUnprocessable()->assertJsonValidationErrors('file');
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
}

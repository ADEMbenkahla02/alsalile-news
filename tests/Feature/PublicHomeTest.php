<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_homepage_shows_published_news_and_hides_drafts(): void
    {
        $author = User::factory()->create();
        $culture = Section::create([
            'slug' => 'culture',
            'name' => ['ar' => 'ثقافة', 'fr' => 'Culture'],
            'is_active' => true,
        ]);
        $sports = Section::create([
            'slug' => 'sports',
            'name' => ['ar' => 'رياضة', 'fr' => 'Sport'],
            'is_active' => true,
        ]);
        $publishedArticle = Article::create([
            'author_id' => $author->id,
            'section_id' => $culture->id,
            'locale' => 'ar',
            'slug' => 'published-culture-story',
            'title' => 'Published culture story',
            'title_ar' => 'خبر ثقافي منشور',
            'content' => 'Public article body',
            'status' => 'draft',
        ]);
        DB::table('articles')->where('id', $publishedArticle->id)->update([
            'status' => 'published',
            'published_at' => now(),
        ]);
        Article::create([
            'author_id' => $author->id,
            'section_id' => $culture->id,
            'locale' => 'ar',
            'slug' => 'private-culture-draft',
            'title' => 'Private culture draft',
            'title_ar' => 'مسودة ثقافية سرية',
            'content' => 'Private draft body',
            'status' => 'draft',
        ]);
        $otherPublishedArticle = Article::create([
            'author_id' => $author->id,
            'section_id' => $sports->id,
            'locale' => 'ar',
            'slug' => 'published-sports-story',
            'title' => 'Published sports story',
            'title_ar' => 'خبر رياضي منشور',
            'content' => 'Public sports body',
            'status' => 'draft',
        ]);
        DB::table('articles')->where('id', $otherPublishedArticle->id)->update([
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);

        $response = $this->get('/');

        $response->assertOk()
            ->assertViewIs('public.home')
            ->assertSee('lang="ar" dir="rtl"', false)
            ->assertSee('خبر ثقافي منشور')
            ->assertSee('خبر رياضي منشور')
            ->assertDontSee('مسودة ثقافية سرية');

        $this->get('/?section=culture')
            ->assertOk()
            ->assertSee('خبر ثقافي منشور')
            ->assertDontSee('خبر رياضي منشور')
            ->assertDontSee('مسودة ثقافية سرية');
    }

    public function test_editorial_login_remains_available_to_guests(): void
    {
        $this->get('/editorial/login')
            ->assertOk()
            ->assertViewIs('editorial.login');
    }
}

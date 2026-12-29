<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Permission;
use App\Models\PublicationDelegation;
use App\Models\Role;
use App\Models\Section;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EditorialAccessProvisioner;
use Database\Seeders\EditorialAccessSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class EditorialSecurityApiTest extends TestCase
{
    use RefreshDatabase;

    private function createChief(): User
    {
        $user = User::factory()->create();
        $role = app(EditorialAccessProvisioner::class)->provisionEditorInChiefRole();
        $user->roles()->attach($role);

        return $user;
    }

    private function createJournalist(): User
    {
        $user = User::factory()->create();
        $role = app(EditorialAccessProvisioner::class)->provisionJournalistRole();
        $user->roles()->attach($role);

        return $user;
    }

    private function createAdmin(): User
    {
        $user = User::factory()->create();
        $role = app(EditorialAccessProvisioner::class)->provisionAdminRole();
        $user->roles()->attach($role);

        return $user;
    }

    private function approveArticle(User $chief, Article $article): Article
    {
        Sanctum::actingAs($chief);

        $this->postJson('/api/v1/articles/'.$article->id.'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        return $article->fresh();
    }

    private function category(Section $section, string $slug): Category
    {
        return Category::create([
            'section_id' => $section->id,
            'slug' => $slug,
            'name' => ['en' => $slug],
        ]);
    }

    private function section(string $slug = 'security'): Section
    {
        return Section::create(['slug' => $slug, 'name' => ['en' => 'Security']]);
    }

    public function test_administrator_can_manage_journalists_and_removed_user_keeps_articles(): void
    {
        $admin = $this->createAdmin();
        $journalist = $this->createJournalist();
        $section = $this->section();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'historical-story',
            'title' => 'Historical story',
            'content' => 'Body',
            'status' => 'draft',
        ]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/journalists', [
            'name' => 'New Reporter',
            'email' => 'reporter@example.com',
            'password' => 'password123',
        ])->assertCreated();
        $this->patchJson('/api/v1/journalists/'.$journalist->id, ['name' => 'Renamed Reporter'])->assertOk();
        $this->postJson('/api/v1/journalists/'.$journalist->id.'/deactivate')->assertOk();
        $this->assertFalse($journalist->fresh()->is_active);
        $this->postJson('/api/v1/journalists/'.$journalist->id.'/reactivate')->assertOk();
        $this->assertTrue($journalist->fresh()->is_active);
        $this->deleteJson('/api/v1/journalists/'.$journalist->id)->assertNoContent();

        $this->assertNotNull(User::withTrashed()->find($journalist->id));
        $this->assertSame($journalist->id, $article->fresh()->author_id);
        $this->assertSame('Renamed Reporter', $article->fresh()->author->name);
    }

    public function test_editor_in_chief_can_no_longer_manage_user_accounts(): void
    {
        $editor = $this->createChief();
        $journalist = $this->createJournalist();
        Sanctum::actingAs($editor);

        $this->getJson('/api/v1/journalists')->assertForbidden();
        $this->postJson('/api/v1/journalists', [
            'name' => 'Unauthorized',
            'email' => 'unauthorized-editor@example.com',
            'password' => 'password123',
        ])->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $journalist->id]);
    }

    public function test_journalist_cannot_manage_accounts_or_another_users_article(): void
    {
        $journalist = $this->createJournalist();
        $other = $this->createJournalist();
        $section = $this->section();
        $ownArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'own-story',
            'title' => 'Own story',
            'content' => 'Body',
            'status' => 'draft',
        ]);
        $article = Article::create([
            'author_id' => $other->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'other-story',
            'title' => 'Other story',
            'content' => 'Body',
            'status' => 'draft',
        ]);
        Sanctum::actingAs($journalist);

        $this->postJson('/api/v1/journalists', [
            'name' => 'Unauthorized',
            'email' => 'unauthorized@example.com',
            'password' => 'password123',
        ])->assertForbidden();
        $this->getJson('/api/v1/articles/'.$article->id.'/management')->assertForbidden();
        $this->patchJson('/api/v1/articles/'.$article->id, ['title' => 'Changed'])->assertForbidden();
        $this->deleteJson('/api/v1/articles/'.$article->id)->assertForbidden();
        $this->getJson('/api/v1/articles/'.$ownArticle->id.'/management')->assertOk();
        $this->patchJson('/api/v1/articles/'.$ownArticle->id, ['title' => 'My changed title'])->assertOk();
    }

    public function test_journalist_cannot_falsify_author_and_cannot_publish_without_delegation(): void
    {
        $journalist = $this->createJournalist();
        $other = $this->createJournalist();
        $section = $this->section();
        Sanctum::actingAs($journalist);

        $created = $this->postJson('/api/v1/articles', [
            'author_id' => $other->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'title' => 'Owned story',
            'content' => 'Body',
        ])->assertCreated();
        $article = Article::findOrFail($created->json('data.id'));
        $this->assertSame($journalist->id, $article->author_id);
        $this->postJson('/api/v1/articles/'.$article->id.'/submit')->assertOk();
        $this->approveArticle($this->createChief(), $article);
        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertForbidden();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'article.publish.refused',
            'auditable_type' => Article::class,
            'auditable_id' => $article->id,
        ]);
    }

    public function test_active_delegation_allows_publish_but_revoked_and_expired_delegations_do_not(): void
    {
        $journalist = $this->createJournalist();
        $chief = $this->createChief();
        $section = $this->section();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'delegated-story',
            'title' => 'Delegated story',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $article);

        Sanctum::actingAs($chief);
        $created = $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
            'starts_at' => now()->subMinute()->toISOString(),
        ])->assertCreated();
        $delegationId = $created->json('data.id');

        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertOk();

        Sanctum::actingAs($chief);
        $this->postJson('/api/v1/publication-delegations/'.$delegationId.'/revoke')->assertOk();
        $revokedArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'revoked-delegation-story',
            'title' => 'Revoked delegation story',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $revokedArticle);
        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$revokedArticle->id.'/publish')->assertForbidden();

        PublicationDelegation::create([
            'journalist_id' => $journalist->id,
            'granted_by' => $chief->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
            'starts_at' => now()->subHour(),
            'expires_at' => now()->subMinute(),
        ]);
        $expiredArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'expired-delegation-story',
            'title' => 'Expired delegation story',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $expiredArticle);
        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$expiredArticle->id.'/publish')->assertForbidden();
    }

    public function test_journalist_cannot_edit_an_approved_article_and_can_publish_the_unchanged_approval(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $section = $this->section();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'approved-is-locked',
            'title' => 'Approved title',
            'content' => 'Approved content',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $article);
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
        ])->assertCreated();

        Sanctum::actingAs($journalist);
        $this->patchJson('/api/v1/articles/'.$article->id, ['title' => 'Unreviewed title'])->assertForbidden();
        $this->assertSame('Approved title', $article->fresh()->title);
        $this->assertSame('approved', $article->fresh()->status);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published');
    }

    public function test_editorial_content_changes_invalidate_approval_until_reapproval(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'reapproval-required',
            'title' => 'Original title',
            'content' => 'Original content',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $article);
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
        ])->assertCreated();

        Sanctum::actingAs($chief);
        $this->patchJson('/api/v1/articles/'.$article->id, ['content' => 'Revised content'])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');
        $this->assertNull($article->fresh()->approved_content_hash);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertForbidden();

        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertForbidden();
        $this->assertSame('submitted', $article->fresh()->status);

        $this->approveArticle($chief, $article->fresh());
        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertOk();
    }

    public function test_eloquent_changes_reset_approval_and_query_builder_changes_fail_the_publish_fingerprint(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'eloquent-approval-change',
            'title' => 'Approved title',
            'content' => 'Approved content',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $article);

        $article->update(['title' => 'Changed through Eloquent']);
        $this->assertSame('submitted', $article->fresh()->status);
        $this->assertNull($article->fresh()->approved_content_hash);

        $this->approveArticle($chief, $article->fresh());
        $approvedHash = $article->fresh()->approved_content_hash;
        DB::table('articles')->where('id', $article->id)->update(['content' => 'Changed through Query Builder']);
        $this->assertSame($approvedHash, $article->fresh()->approved_content_hash);

        Sanctum::actingAs($chief);
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
        ])->assertCreated();
        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertForbidden();
    }

    public function test_direct_eloquent_writes_cannot_publish_an_article(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'model-publish-guard',
            'title' => 'Approved title',
            'content' => 'Approved content',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $article);

        try {
            $article->update(['status' => 'published']);
            $this->fail('A model update must not publish an article outside the authorized workflow.');
        } catch (\LogicException) {
        }

        $this->assertSame('approved', $article->fresh()->status);
        $this->assertTrue($article->fresh()->hasCurrentApproval());
    }

    public function test_articles_cannot_be_created_as_approved_or_published(): void
    {
        $journalist = $this->createJournalist();
        $attributes = [
            'author_id' => $journalist->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'direct-publication',
            'title' => 'Direct publication',
            'content' => 'Body',
        ];

        foreach (['approved', 'published'] as $status) {
            try {
                Article::create([...$attributes, 'status' => $status]);
                $this->fail('Articles must enter the editorial workflow before approval or publication.');
            } catch (\LogicException) {
            }
        }

        $this->assertDatabaseCount('articles', 0);
    }

    public function test_deactivated_user_cannot_login_or_use_old_token(): void
    {
        $admin = $this->createAdmin();
        $journalist = $this->createJournalist();
        $journalist->update(['password' => 'password123']);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $journalist->email,
            'password' => 'password123',
        ])->assertOk();
        $token = $login->json('token');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/journalists/'.$journalist->id.'/deactivate')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', [
            'email' => $journalist->email,
            'password' => 'password123',
        ])->assertUnprocessable();
    }

    public function test_removed_user_cannot_reuse_old_token_and_historical_signature_remains(): void
    {
        $admin = $this->createAdmin();
        $journalist = $this->createJournalist();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'retired-signature',
            'title' => 'Retired signature',
            'content' => 'Body',
            'status' => 'draft',
        ]);
        $journalist->update(['password' => 'password123']);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $journalist->email,
            'password' => 'password123',
        ])->assertOk()->json('token');

        Sanctum::actingAs($admin);
        $this->deleteJson('/api/v1/journalists/'.$journalist->id)->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->assertSame($journalist->id, $article->fresh()->author_id);
        $this->assertSame($journalist->name, $article->fresh()->author->name);
    }

    public function test_audit_logs_are_readable_only_by_editor_and_immutable(): void
    {
        $chief = $this->createChief();
        $admin = $this->createAdmin();
        $journalist = $this->createJournalist();
        Sanctum::actingAs($journalist);
        $this->getJson('/api/v1/audit-logs')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/journalists', [
            'name' => 'Audited Reporter',
            'email' => 'audited@example.com',
            'password' => 'password123',
        ])->assertCreated();

        Sanctum::actingAs($chief);
        $this->getJson('/api/v1/audit-logs')->assertOk();
        $log = AuditLog::where('action', 'journalist.created')->firstOrFail();
        $this->assertNotNull($log->actor_id);
        $this->assertNotNull($log->created_at);

        $this->expectException(\LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_journalist_created_by_api_receives_only_base_permissions_and_can_create_articles(): void
    {
        $chief = $this->createChief();
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/journalists', [
            'name' => 'Provisioned Reporter',
            'email' => 'provisioned@example.com',
            'password' => 'password123',
        ])->assertCreated();
        $journalist = User::with('roles.permissions')->findOrFail($response->json('data.id'));
        $permissions = $journalist->roles->flatMap->permissions->pluck('name')->unique()->sort()->values()->all();
        $this->assertSame([
            'articles.create',
            'articles.submit',
            'articles.update',
            'media.create',
            'media.read',
            'media.update',
        ], $permissions);

        Sanctum::actingAs($journalist);
        $section = $this->section();
        $articleResponse = $this->postJson('/api/v1/articles', [
            'section_id' => $section->id,
            'locale' => 'en',
            'title' => 'Provisioned article',
            'content' => 'Created by the real journalist endpoint.',
        ])->assertCreated();
        $article = Article::findOrFail($articleResponse->json('data.id'));
        $this->assertSame($journalist->id, $article->author_id);

        $this->postJson('/api/v1/articles/'.$article->id.'/submit')->assertOk();
        $this->approveArticle($chief, $article);
        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertForbidden();
    }

    public function test_generic_publish_permission_does_not_bypass_delegation_or_article_ownership(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $publishPermission = Permission::firstOrCreate(
            ['name' => 'articles.publish'],
            ['label' => 'Publish'],
        );
        $journalist->roles()->first()->permissions()->attach($publishPermission);
        $section = $this->section();
        $ownArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'generic-permission-own-story',
            'title' => 'Generic permission own story',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $ownArticle);
        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$ownArticle->id.'/publish')->assertForbidden();

        $publisher = User::factory()->create();
        $role = Role::create(['name' => 'publisher', 'label' => 'Publisher']);
        $role->permissions()->attach(Permission::firstOrCreate(
            ['name' => 'articles.publish'],
            ['label' => 'Publish'],
        ));
        $publisher->roles()->attach($role);

        $owner = $this->createJournalist();
        $article = Article::create([
            'author_id' => $owner->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'third-party-story',
            'title' => 'Third-party story',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $article);
        Sanctum::actingAs($publisher);

        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertForbidden();
        $this->assertSame('approved', $article->fresh()->status);
    }

    public function test_guest_cannot_access_editorial_endpoints_or_create_articles(): void
    {
        $this->getJson('/api/v1/editorial/articles')->assertUnauthorized();
        $this->getJson('/api/v1/journalists')->assertUnauthorized();
        $this->postJson('/api/v1/articles', [
            'section_id' => 1,
            'locale' => 'en',
            'title' => 'Anonymous article',
            'content' => 'Body',
        ])->assertUnauthorized();
    }

    public function test_generic_review_permission_does_not_grant_article_review_access(): void
    {
        $reviewer = User::factory()->create();
        $role = Role::create(['name' => 'reviewer', 'label' => 'Reviewer']);
        $role->permissions()->attach(Permission::create(['name' => 'articles.review', 'label' => 'Review']));
        $reviewer->roles()->attach($role);
        $article = Article::create([
            'author_id' => $this->createJournalist()->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'review-boundary',
            'title' => 'Review boundary',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        Sanctum::actingAs($reviewer);

        $this->postJson('/api/v1/articles/'.$article->id.'/approve')->assertForbidden();
        $this->assertSame('submitted', $article->fresh()->status);
    }

    public function test_delegation_scope_is_strict_and_out_of_scope_articles_are_refused(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $allowedSection = $this->section('allowed');
        $otherSection = $this->section('not-allowed');
        $allowedArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $allowedSection->id,
            'locale' => 'en',
            'slug' => 'allowed-story',
            'title' => 'Allowed story',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $outOfScopeArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $otherSection->id,
            'locale' => 'en',
            'slug' => 'out-of-scope-story',
            'title' => 'Out of scope story',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $otherJournalistArticle = Article::create([
            'author_id' => $this->createJournalist()->id,
            'section_id' => $allowedSection->id,
            'locale' => 'en',
            'slug' => 'other-owner-story',
            'title' => 'Other owner story',
            'content' => 'Body',
            'status' => 'submitted',
        ]);

        $this->approveArticle($chief, $allowedArticle);
        $this->approveArticle($chief, $outOfScopeArticle);
        $this->approveArticle($chief, $otherJournalistArticle);

        Sanctum::actingAs($chief);
        $delegation = $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => [
                'operations' => ['publish'],
                'global' => false,
                'section_ids' => [$allowedSection->id],
            ],
        ])->assertCreated();

        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$allowedArticle->id.'/publish')->assertOk();
        $this->postJson('/api/v1/articles/'.$outOfScopeArticle->id.'/publish')->assertForbidden();
        $this->postJson('/api/v1/articles/'.$otherJournalistArticle->id.'/publish')->assertForbidden();

        Sanctum::actingAs($chief);
        $this->patchJson('/api/v1/publication-delegations/'.$delegation->json('data.id'), [
            'scope' => ['operations' => ['publish'], 'global' => true],
        ])->assertNotFound();
        Sanctum::actingAs($this->createJournalist());
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
        ])->assertForbidden();
    }

    public function test_future_delegation_does_not_allow_early_publication(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'future-delegation',
            'title' => 'Future delegation',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $pendingArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $article->section_id,
            'locale' => 'en',
            'slug' => 'unapproved-future-delegation',
            'title' => 'Unapproved future delegation',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->travelTo(now()->startOfSecond());

        $this->approveArticle($chief, $article);
        Sanctum::actingAs($chief);
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
            'starts_at' => now()->addHour()->toISOString(),
            'expires_at' => now()->addHours(2)->toISOString(),
        ])->assertCreated();

        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertForbidden();
        $this->travel(61)->minutes();
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertOk();
        $this->postJson('/api/v1/articles/'.$pendingArticle->id.'/publish')->assertForbidden();
    }

    public function test_category_scoped_delegation_allows_only_the_granted_category(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $section = $this->section('category-scope');
        $allowedCategory = $this->category($section, 'allowed-category');
        $otherCategory = $this->category($section, 'other-category');
        $allowedArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'category_id' => $allowedCategory->id,
            'locale' => 'en',
            'slug' => 'category-allowed',
            'title' => 'Category allowed',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $outOfScopeArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'category_id' => $otherCategory->id,
            'locale' => 'en',
            'slug' => 'category-out-of-scope',
            'title' => 'Category out of scope',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $allowedArticle);
        $this->approveArticle($chief, $outOfScopeArticle);

        Sanctum::actingAs($chief);
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => [
                'operations' => ['publish'],
                'global' => false,
                'category_ids' => [$allowedCategory->id],
            ],
        ])->assertCreated();

        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$allowedArticle->id.'/publish')->assertOk();
        $this->postJson('/api/v1/articles/'.$outOfScopeArticle->id.'/publish')->assertForbidden();
    }

    public function test_combined_section_and_category_scope_requires_both_filters_to_match(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $allowedSection = $this->section('combined-allowed');
        $otherSection = $this->section('combined-other');
        $allowedCategory = $this->category($allowedSection, 'combined-allowed-category');
        $otherCategory = $this->category($allowedSection, 'combined-other-category');
        $allowedArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $allowedSection->id,
            'category_id' => $allowedCategory->id,
            'locale' => 'en',
            'slug' => 'combined-scope-allowed',
            'title' => 'Combined scope allowed',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $wrongCategoryArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $allowedSection->id,
            'category_id' => $otherCategory->id,
            'locale' => 'en',
            'slug' => 'combined-scope-wrong-category',
            'title' => 'Combined scope wrong category',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $wrongSectionArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $otherSection->id,
            'category_id' => $allowedCategory->id,
            'locale' => 'en',
            'slug' => 'combined-scope-wrong-section',
            'title' => 'Combined scope wrong section',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $allowedArticle);
        $this->approveArticle($chief, $wrongCategoryArticle);
        $this->approveArticle($chief, $wrongSectionArticle);

        Sanctum::actingAs($chief);
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => [
                'operations' => ['publish'],
                'global' => false,
                'section_ids' => [$allowedSection->id],
                'category_ids' => [$allowedCategory->id],
            ],
        ])->assertCreated();

        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$allowedArticle->id.'/publish')->assertOk();
        $this->postJson('/api/v1/articles/'.$wrongCategoryArticle->id.'/publish')->assertForbidden();
        $this->postJson('/api/v1/articles/'.$wrongSectionArticle->id.'/publish')->assertForbidden();
    }

    public function test_delegation_start_and_expiration_boundaries_are_enforced(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 12:00:00'));
        $chief = $this->createChief();
        $futureJournalist = $this->createJournalist();
        $expiredJournalist = $this->createJournalist();
        $futureSection = $this->section('future-boundary');
        $expiredSection = $this->section('expiration-boundary');
        $futureArticle = Article::create([
            'author_id' => $futureJournalist->id,
            'section_id' => $futureSection->id,
            'locale' => 'en',
            'slug' => 'future-boundary-article',
            'title' => 'Future boundary article',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $expiredArticle = Article::create([
            'author_id' => $expiredJournalist->id,
            'section_id' => $expiredSection->id,
            'locale' => 'en',
            'slug' => 'expiration-boundary-article',
            'title' => 'Expiration boundary article',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $futureArticle);
        $this->approveArticle($chief, $expiredArticle);

        Sanctum::actingAs($chief);
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $futureJournalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
            'starts_at' => now()->addSecond()->toISOString(),
            'expires_at' => now()->addSeconds(10)->toISOString(),
        ])->assertCreated();
        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $expiredJournalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
            'starts_at' => now()->subSecond()->toISOString(),
            'expires_at' => now()->addSeconds(2)->toISOString(),
        ])->assertCreated();

        Sanctum::actingAs($futureJournalist);
        $this->postJson('/api/v1/articles/'.$futureArticle->id.'/publish')->assertForbidden();
        $this->travelTo(Carbon::parse('2026-12-24 12:00:01'));
        $this->postJson('/api/v1/articles/'.$futureArticle->id.'/publish')->assertOk();

        Sanctum::actingAs($expiredJournalist);
        $this->travelTo(Carbon::parse('2026-12-24 12:00:02'));
        $this->postJson('/api/v1/articles/'.$expiredArticle->id.'/publish')->assertForbidden();
        $this->travelTo(Carbon::parse('2026-12-24 12:00:03'));
        $this->postJson('/api/v1/articles/'.$expiredArticle->id.'/publish')->assertForbidden();
    }

    public function test_journalist_cannot_revoke_a_delegation_and_revocation_blocks_publication(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'revocation-boundary',
            'title' => 'Revocation boundary',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        $this->approveArticle($chief, $article);

        Sanctum::actingAs($chief);
        $delegationId = $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/publication-delegations/'.$delegationId.'/revoke')->assertForbidden();

        Sanctum::actingAs($chief);
        $this->postJson('/api/v1/publication-delegations/'.$delegationId.'/revoke')->assertOk();
        $this->getJson('/api/v1/publication-delegations')->assertOk();

        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertForbidden();
    }

    public function test_invalid_delegation_scope_and_unknown_keys_are_rejected(): void
    {
        Sanctum::actingAs($this->createChief());
        $journalist = $this->createJournalist();

        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => true, 'unexpected' => true],
        ])->assertUnprocessable()->assertJsonValidationErrors('scope');

        $this->postJson('/api/v1/publication-delegations', [
            'journalist_id' => $journalist->id,
            'scope' => ['operations' => ['publish'], 'global' => false],
        ])->assertUnprocessable()->assertJsonValidationErrors('scope');
    }

    public function test_journalist_cannot_list_other_authors_articles_and_editor_can_filter_all_articles(): void
    {
        $journalist = $this->createJournalist();
        $other = $this->createJournalist();
        $section = $this->section();
        $ownArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'own-listing-story',
            'title' => 'Own listing story',
            'content' => 'Own searchable content',
            'status' => 'draft',
        ]);
        Article::create([
            'author_id' => $other->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'other-listing-story',
            'title' => 'Other listing story',
            'content' => 'Other searchable content',
            'status' => 'draft',
        ]);

        Sanctum::actingAs($journalist);
        $ownList = $this->getJson('/api/v1/editorial/articles?status=draft&search=Own')->assertOk();
        $this->assertSame([$ownArticle->id], collect($ownList->json('data'))->pluck('id')->all());
        $this->getJson('/api/v1/editorial/articles?journalist_id='.$other->id)
            ->assertOk()
            ->assertJsonMissing(['title' => 'Other listing story']);

        Sanctum::actingAs($this->createChief());
        $editorList = $this->getJson('/api/v1/editorial/articles?journalist_id='.$other->id.'&section_id='.$section->id.'&status=draft')->assertOk();
        $this->assertSame(['Other listing story'], collect($editorList->json('data'))->pluck('title')->all());
    }

    public function test_editorial_list_filters_dates_validates_inputs_and_paginates_over_http(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();

        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        $firstSection = $this->section('date-first');
        Article::create([
            'author_id' => $journalist->id,
            'section_id' => $firstSection->id,
            'locale' => 'en',
            'slug' => 'date-first-article',
            'title' => 'First date article',
            'content' => 'Body',
            'status' => 'draft',
        ]);
        $this->travelTo(Carbon::parse('2026-12-21 10:00:00'));
        $middleSection = $this->section('date-middle');
        $middleArticle = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $middleSection->id,
            'locale' => 'en',
            'slug' => 'date-middle-article',
            'title' => 'Middle date article',
            'content' => 'Body',
            'status' => 'draft',
        ]);
        $this->travelTo(Carbon::parse('2026-12-22 10:00:00'));
        $lastSection = $this->section('date-last');
        Article::create([
            'author_id' => $journalist->id,
            'section_id' => $lastSection->id,
            'locale' => 'en',
            'slug' => 'date-last-article',
            'title' => 'Last date article',
            'content' => 'Body',
            'status' => 'draft',
        ]);

        Sanctum::actingAs($chief);
        $this->getJson('/api/v1/editorial/articles?date_from=2026-12-21&date_to=2026-12-21')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $middleArticle->id);
        $this->getJson('/api/v1/editorial/articles?date_from=not-a-date')->assertUnprocessable();
        $this->getJson('/api/v1/editorial/articles?date_from=2026-12-22&date_to=2026-12-21')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_to');
        $this->getJson('/api/v1/editorial/articles?per_page=0')->assertUnprocessable();
        $this->getJson('/api/v1/editorial/articles?page=0')->assertUnprocessable();

        $this->getJson('/api/v1/editorial/articles?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('current_page', 2)
            ->assertJsonPath('per_page', 1);
    }

    public function test_editor_in_chief_accounts_cannot_be_deactivated_removed_or_modified_as_journalists(): void
    {
        $chief = $this->createChief();
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/journalists/'.$chief->id.'/deactivate')->assertNotFound();
        $this->deleteJson('/api/v1/journalists/'.$chief->id)->assertNotFound();
        $this->patchJson('/api/v1/journalists/'.$chief->id, ['name' => 'Tampered'])->assertNotFound();
        $this->assertTrue($chief->fresh()->is_active);
        $this->assertSame($chief->name, $chief->fresh()->name);
    }

    public function test_audit_values_capture_real_before_and_after_states(): void
    {
        $chief = $this->createChief();
        $journalist = $this->createJournalist();
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $this->section()->id,
            'locale' => 'en',
            'slug' => 'audit-values',
            'title' => 'Before title',
            'content' => 'Body',
            'status' => 'submitted',
        ]);
        Sanctum::actingAs($journalist);

        $this->patchJson('/api/v1/articles/'.$article->id, ['title' => 'After title'])->assertOk();
        $this->assertSame('submitted', $article->fresh()->status);
        $this->approveArticle($chief, $article);
        $this->postJson('/api/v1/articles/'.$article->id.'/publish')->assertOk();

        $updateLog = AuditLog::where('action', 'article.updated')->firstOrFail();
        $this->assertSame(['title' => 'Before title'], $updateLog->old_values);
        $this->assertSame(['title' => 'After title'], $updateLog->new_values);
        $publishLog = AuditLog::where('action', 'article.published')->firstOrFail();
        $this->assertSame('approved', $publishLog->old_values['status']);
        $this->assertSame('published', $publishLog->new_values['status']);
    }

    public function test_audit_failure_rolls_back_article_mutation(): void
    {
        $journalist = $this->createJournalist();
        $section = $this->section();
        Sanctum::actingAs($journalist);
        $this->mock(AuditLogger::class, function (MockInterface $mock): void {
            $mock->shouldReceive('log')->once()->andThrow(new RuntimeException('Audit storage unavailable.'));
        });

        $this->postJson('/api/v1/articles', [
            'section_id' => $section->id,
            'locale' => 'en',
            'title' => 'Must roll back',
            'content' => 'Body',
        ])->assertInternalServerError();

        $this->assertDatabaseMissing('articles', ['title' => 'Must roll back']);
    }

    public function test_query_builder_cannot_update_or_delete_audit_logs(): void
    {
        $log = AuditLog::create([
            'action' => 'test.event',
            'auditable_type' => Article::class,
            'auditable_id' => 1,
        ]);

        try {
            DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'tampered']);
            $this->fail('Query Builder update unexpectedly succeeded.');
        } catch (QueryException) {
            $this->assertSame('test.event', $log->fresh()->action);
        }

        try {
            DB::table('audit_logs')->where('id', $log->id)->delete();
            $this->fail('Query Builder delete unexpectedly succeeded.');
        } catch (QueryException) {
            $this->assertModelExists($log->fresh());
        }

        try {
            DB::table('audit_logs')->truncate();
            $this->fail('Query Builder truncate unexpectedly succeeded.');
        } catch (QueryException) {
            $this->assertModelExists($log->fresh());
        }

        try {
            AuditLog::query()->whereKey($log->id)->update(['action' => 'tampered']);
            $this->fail('Eloquent builder update unexpectedly succeeded.');
        } catch (\LogicException) {
            $this->assertSame('test.event', $log->fresh()->action);
        }

        try {
            AuditLog::query()->whereKey($log->id)->delete();
            $this->fail('Eloquent Builder delete unexpectedly succeeded.');
        } catch (\LogicException) {
            $this->assertModelExists($log->fresh());
        }

        try {
            AuditLog::truncate();
            $this->fail('Eloquent truncate unexpectedly succeeded.');
        } catch (\LogicException) {
            $this->assertModelExists($log->fresh());
        }
    }

    public function test_audit_logs_reject_model_deletion_http_writes_and_actor_cascade_deletion(): void
    {
        $actor = User::factory()->create();
        $log = AuditLog::create([
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'action' => 'cascade.protection',
            'auditable_type' => Article::class,
            'auditable_id' => 1,
        ]);

        try {
            $log->delete();
            $this->fail('AuditLog model delete unexpectedly succeeded.');
        } catch (\LogicException) {
            $this->assertModelExists($log->fresh());
        }

        $this->putJson('/api/v1/audit-logs/'.$log->id, ['action' => 'tampered'])->assertStatus(405);
        $this->deleteJson('/api/v1/audit-logs/'.$log->id)->assertStatus(405);

        try {
            $actor->forceDelete();
            $this->fail('Deleting an audit actor unexpectedly succeeded.');
        } catch (QueryException) {
            $this->assertModelExists($actor->fresh());
            $this->assertSame($actor->id, $log->fresh()->actor_id);
        }
    }

    public function test_audit_logger_redacts_nested_password_token_and_secret_fields(): void
    {
        $log = app(AuditLogger::class)->logWithoutModel(
            'test.redaction',
            'system',
            null,
            ['credentials' => ['password' => 'hidden', 'api_token' => 'hidden', 'status' => 'safe']],
            ['client_secret' => 'hidden', 'status' => 'before'],
            ['client_secret' => 'hidden', 'status' => 'active'],
        );

        $this->assertSame(['credentials' => ['status' => 'safe']], $log->details);
        $this->assertSame(['status' => 'before'], $log->old_values);
        $this->assertSame(['status' => 'active'], $log->new_values);
    }

    public function test_database_seeder_provisions_editorial_roles_and_permissions(): void
    {
        $this->seed();

        $journalistRole = Role::with('permissions')->where('name', 'journalist')->firstOrFail();
        $this->assertSame(
            ['articles.create', 'articles.submit', 'articles.update', 'media.create', 'media.read', 'media.update'],
            $journalistRole->permissions->pluck('name')->sort()->values()->all(),
        );
        $this->assertTrue(Role::where('name', 'editor-in-chief')->exists());
        $this->assertTrue(Role::where('name', 'admin')->exists());
        $this->assertFalse(
            Role::query()->where('name', 'editor-in-chief')->firstOrFail()->permissions()->where('name', 'journalists.manage')->exists(),
        );
    }

    public function test_editorial_seeder_is_repeatable_and_preserves_custom_permissions_and_business_data(): void
    {
        $this->seed(EditorialAccessSeeder::class);
        $journalistRole = Role::where('name', 'journalist')->firstOrFail();
        $chiefRole = Role::where('name', 'editor-in-chief')->firstOrFail();
        $customPermission = Permission::create(['name' => 'editorial.custom', 'label' => 'Custom editorial']);
        $journalistRole->permissions()->attach($customPermission);
        $chiefRole->permissions()->attach($customPermission);
        $journalist = $this->createJournalist();
        $section = $this->section('seed-repeatability');
        $article = Article::create([
            'author_id' => $journalist->id,
            'section_id' => $section->id,
            'locale' => 'en',
            'slug' => 'seed-repeatability-article',
            'title' => 'Seed repeatability',
            'content' => 'Business data survives',
            'status' => 'draft',
        ]);
        $roleCount = Role::count();
        $permissionCount = Permission::count();

        $this->seed(EditorialAccessSeeder::class);
        $this->seed(EditorialAccessSeeder::class);

        $this->assertSame($roleCount, Role::count());
        $this->assertSame($permissionCount, Permission::count());
        $this->assertTrue($journalistRole->fresh()->permissions()->whereKey($customPermission->id)->exists());
        $this->assertTrue($chiefRole->fresh()->permissions()->whereKey($customPermission->id)->exists());
        $this->assertModelExists($article->fresh());
        $this->assertTrue($journalistRole->fresh()->permissions()->where('name', 'articles.create')->exists());
        $this->assertFalse($journalistRole->fresh()->permissions()->where('name', 'articles.publish')->exists());
    }
}

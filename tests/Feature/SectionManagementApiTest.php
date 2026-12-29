<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\User;
use Database\Seeders\EditorialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SectionManagementApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_seeder_creates_twelve_rubrics_and_is_repeatable(): void
    {
        $this->seed(EditorialCatalogSeeder::class);
        $this->seed(EditorialCatalogSeeder::class);

        $this->assertDatabaseCount('sections', 12);
        $this->assertDatabaseCount('categories', 24);
        $this->assertSame(12, Section::query()->where('is_active', true)->count());

        foreach (Section::query()->with('categories')->get() as $section) {
            $sectionLocales = array_keys($section->name);
            sort($sectionLocales);
            $this->assertSame(['ar', 'en', 'fr'], $sectionLocales);
            $this->assertSame(2, $section->categories->count());

            foreach ($section->categories as $category) {
                $this->assertSame($section->id, $category->section_id);
                $categoryLocales = array_keys($category->name);
                sort($categoryLocales);
                $this->assertSame(['ar', 'en', 'fr'], $categoryLocales);
            }
        }
    }

    public function test_only_editor_in_chief_can_create_and_manage_rubrics_and_subrubrics(): void
    {
        $journalist = User::factory()->create();
        $journalistRole = Role::create(['name' => 'journalist', 'label' => 'Journaliste']);
        $journalist->roles()->attach($journalistRole);
        Sanctum::actingAs($journalist);
        $this->postJson('/api/v1/editorial/sections', [
            'slug' => 'news',
            'name' => ['fr' => 'Actualités', 'ar' => 'أخبار'],
        ])->assertForbidden();

        $editor = $this->editorInChief();
        Sanctum::actingAs($editor);
        $this->actingAs($editor, 'web')->get(route('editorial.sections.index'))->assertOk()->assertSee('Gestion des rubriques');
        $createdSection = $this->postJson('/api/v1/editorial/sections', [
            'slug' => 'news',
            'name' => ['fr' => 'Actualités', 'ar' => 'أخبار', 'en' => 'News'],
        ])->assertCreated()->json('data.id');
        $section = Section::findOrFail($createdSection);
        $parentId = $this->postJson('/api/v1/editorial/categories', [
            'section_id' => $section->id,
            'slug' => 'local',
            'name' => ['fr' => 'Local', 'ar' => 'محلي'],
        ])->assertCreated()->json('data.id');
        $childId = $this->postJson('/api/v1/editorial/categories', [
            'section_id' => $section->id,
            'parent_id' => $parentId,
            'slug' => 'city',
            'name' => ['fr' => 'Ville', 'ar' => 'مدينة'],
        ])->assertCreated()->json('data.id');

        $this->patchJson('/api/v1/editorial/sections/'.$section->id, [
            'name' => ['fr' => 'Actualités locales', 'ar' => 'أخبار محلية'],
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);
        $this->patchJson('/api/v1/editorial/categories/'.$childId, [
            'name' => ['fr' => 'Centre-ville', 'ar' => 'وسط المدينة'],
        ])->assertOk()->assertJsonPath('data.name.fr', 'Centre-ville');
        $this->deleteJson('/api/v1/editorial/categories/'.$childId)->assertNoContent();
        $this->assertDatabaseMissing('categories', ['id' => $childId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'section.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'category.deleted']);
    }

    public function test_subcategory_cannot_be_created_under_another_sections_parent(): void
    {
        $editor = $this->editorInChief();
        $firstSection = Section::create(['slug' => 'first', 'name' => ['fr' => 'Première', 'ar' => 'الأول']]);
        $secondSection = Section::create(['slug' => 'second', 'name' => ['fr' => 'Deuxième', 'ar' => 'الثاني']]);
        $parent = $firstSection->categories()->create(['slug' => 'first-parent', 'name' => ['fr' => 'Parent', 'ar' => 'أصل']]);
        Sanctum::actingAs($editor);

        $this->postJson('/api/v1/editorial/categories', [
            'section_id' => $secondSection->id,
            'parent_id' => $parent->id,
            'slug' => 'bad-child',
            'name' => ['fr' => 'Invalide', 'ar' => 'خطأ'],
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
    }

    public function test_subcategory_cannot_be_deleted_when_articles_or_children_depend_on_it(): void
    {
        $editor = $this->editorInChief();
        $section = Section::create(['slug' => 'protected-catalog', 'name' => ['fr' => 'Catalogue protégé', 'ar' => 'تصنيف محمي']]);
        $usedCategory = $section->categories()->create(['slug' => 'used-category', 'name' => ['fr' => 'Utilisée', 'ar' => 'مستخدمة']]);
        $childCategory = $section->categories()->create([
            'parent_id' => $usedCategory->id,
            'slug' => 'child-category',
            'name' => ['fr' => 'Enfant', 'ar' => 'فرعي'],
        ]);
        $article = Article::create([
            'author_id' => $editor->id,
            'section_id' => $section->id,
            'category_id' => $childCategory->id,
            'locale' => 'fr',
            'slug' => 'category-linked-story',
            'title' => 'Article lié à une sous-rubrique',
            'content' => 'Contenu',
        ]);
        Sanctum::actingAs($editor);

        $this->deleteJson('/api/v1/editorial/categories/'.$childCategory->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'category' => 'Une sous-rubrique utilisée par des articles ne peut pas être supprimée. Réaffectez explicitement les articles avant de la supprimer.',
            ]);
        $this->deleteJson('/api/v1/editorial/categories/'.$usedCategory->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'category' => 'Une sous-rubrique ayant des sous-rubriques enfants ne peut pas être supprimée.',
            ]);

        $this->assertDatabaseHas('categories', ['id' => $childCategory->id, 'parent_id' => $usedCategory->id]);
        $this->assertSame($childCategory->id, $article->refresh()->category_id);
    }

    private function editorInChief(): User
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'editor-in-chief', 'label' => 'Rédacteur en chef']);
        $permission = Permission::create(['name' => 'catalog.manage', 'label' => 'Gérer les rubriques']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        return $user;
    }
}

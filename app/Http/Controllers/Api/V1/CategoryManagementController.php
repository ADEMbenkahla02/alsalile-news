<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Category;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryManagementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeCatalogManagement($request);
        $categories = Category::query()
            ->with(['section', 'parent', 'children'])
            ->when($request->filled('section_id'), fn ($query) => $query->where('section_id', $request->integer('section_id')))
            ->orderBy('section_id')
            ->orderBy('parent_id')
            ->orderBy('id')
            ->paginate(50);

        return response()->json($categories);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeCatalogManagement($request);
        $data = $request->validate([
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:categories,slug'],
            'name' => ['required', 'array:fr,ar,en'],
            'name.fr' => ['required', 'string', 'max:255'],
            'name.ar' => ['required', 'string', 'max:255'],
            'name.en' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $this->validateParent($data['parent_id'] ?? null, $data['section_id']);
        $category = DB::transaction(function () use ($data, $request): Category {
            $category = Category::create($data);
            app(AuditLogger::class)->log('category.created', $category, ['slug' => $category->slug], null, $category->only(['section_id', 'parent_id', 'name', 'is_active']), $request);

            return $category;
        });

        return response()->json(['data' => $category], 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $this->authorizeCatalogManagement($request);
        $data = $request->validate([
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id', Rule::notIn([$category->id])],
            'slug' => ['sometimes', 'required', 'string', 'max:255', 'alpha_dash', Rule::unique('categories', 'slug')->ignore($category->id)],
            'name' => ['sometimes', 'required', 'array:fr,ar,en'],
            'name.fr' => ['required_with:name', 'string', 'max:255'],
            'name.ar' => ['required_with:name', 'string', 'max:255'],
            'name.en' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('parent_id', $data)) {
            $this->validateParent($data['parent_id'], $category->section_id, $category);
        }
        $category = DB::transaction(function () use ($category, $data, $request): Category {
            $oldValues = $category->only(array_keys($data));
            $category->update($data);
            app(AuditLogger::class)->log('category.updated', $category, null, $oldValues, $category->only(array_keys($data)), $request);

            return $category->refresh();
        });

        return response()->json(['data' => $category]);
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        $this->authorizeCatalogManagement($request);
        DB::transaction(function () use ($category, $request): void {
            $category = Category::query()->lockForUpdate()->findOrFail($category->id);
            if (Article::withTrashed()->where('category_id', $category->id)->exists()) {
                throw ValidationException::withMessages([
                    'category' => ['Une sous-rubrique utilisée par des articles ne peut pas être supprimée. Réaffectez explicitement les articles avant de la supprimer.'],
                ]);
            }

            if ($category->children()->exists()) {
                throw ValidationException::withMessages([
                    'category' => ['Une sous-rubrique ayant des sous-rubriques enfants ne peut pas être supprimée.'],
                ]);
            }

            app(AuditLogger::class)->log('category.deleted', $category, null, $category->only(['section_id', 'slug', 'name']), null, $request);
            $category->delete();
        });

        return response()->json([], 204);
    }

    private function validateParent(?int $parentId, int $sectionId, ?Category $category = null): void
    {
        if ($parentId === null) {
            return;
        }

        $parent = Category::query()->findOrFail($parentId);
        if ($parent->section_id !== $sectionId) {
            throw ValidationException::withMessages(['parent_id' => ['La sous-rubrique doit appartenir à la même rubrique.']]);
        }

        while ($parent !== null) {
            if ($category !== null && $parent->id === $category->id) {
                throw ValidationException::withMessages(['parent_id' => ['Une sous-rubrique ne peut pas devenir sa propre descendante.']]);
            }

            $parent = $parent->parent;
        }
    }

    private function authorizeCatalogManagement(Request $request): void
    {
        abort_unless(
            $request->user()->isEditorInChief() && $request->user()->hasPermission('catalog.manage'),
            403,
        );
    }
}

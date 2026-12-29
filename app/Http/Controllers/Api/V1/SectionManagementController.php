<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Section;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SectionManagementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeCatalogManagement($request);

        return response()->json(Section::query()->with('categories')->orderBy('sort_order')->orderBy('id')->paginate(30));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeCatalogManagement($request);
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:sections,slug'],
            'name' => ['required', 'array:fr,ar,en'],
            'name.fr' => ['required', 'string', 'max:255'],
            'name.ar' => ['required', 'string', 'max:255'],
            'name.en' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);
        $section = DB::transaction(function () use ($data, $request): Section {
            $section = Section::create($data);
            app(AuditLogger::class)->log('section.created', $section, ['slug' => $section->slug], null, $section->only(['name', 'is_active']), $request);

            return $section;
        });

        return response()->json(['data' => $section], 201);
    }

    public function update(Request $request, Section $section): JsonResponse
    {
        $this->authorizeCatalogManagement($request);
        $data = $request->validate([
            'slug' => ['sometimes', 'required', 'string', 'max:255', 'alpha_dash', Rule::unique('sections', 'slug')->ignore($section->id)],
            'name' => ['sometimes', 'required', 'array:fr,ar,en'],
            'name.fr' => ['required_with:name', 'string', 'max:255'],
            'name.ar' => ['required_with:name', 'string', 'max:255'],
            'name.en' => ['nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);
        $section = DB::transaction(function () use ($section, $data, $request): Section {
            $oldValues = $section->only(array_keys($data));
            $section->update($data);
            app(AuditLogger::class)->log('section.updated', $section, null, $oldValues, $section->only(array_keys($data)), $request);

            return $section->refresh();
        });

        return response()->json(['data' => $section]);
    }

    public function destroy(Request $request, Section $section): JsonResponse
    {
        $this->authorizeCatalogManagement($request);
        abort_if(
            Article::withTrashed()->where('section_id', $section->id)->exists(),
            409,
            'Une rubrique contenant des articles ne peut pas être supprimée.',
        );

        DB::transaction(function () use ($section, $request): void {
            app(AuditLogger::class)->log('section.deleted', $section, null, $section->only(['slug', 'name']), null, $request);
            $section->delete();
        });

        return response()->json([], 204);
    }

    private function authorizeCatalogManagement(Request $request): void
    {
        abort_unless(
            $request->user()->isEditorInChief() && $request->user()->hasPermission('catalog.manage'),
            403,
        );
    }
}

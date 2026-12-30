<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Section;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicHomeController extends Controller
{
    public function index(Request $request): View
    {
        $sections = Section::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'slug', 'name']);
        $requestedSection = $request->query('section');
        $selectedSection = is_string($requestedSection)
            ? $sections->firstWhere('slug', $requestedSection)
            : null;

        $articles = Article::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->with(['section', 'media'])
            ->when(
                $selectedSection,
                fn ($query) => $query->where('section_id', $selectedSection->id),
            )
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(13)
            ->get();

        return view('public.home', [
            'articles' => $articles,
            'sections' => $sections,
            'selectedSection' => $selectedSection,
        ]);
    }
}

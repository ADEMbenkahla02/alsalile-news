<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Models\NewspaperEdition;
use App\Models\Section;
use App\Models\Sport;
use App\Models\SportsMatch;
use App\Models\Standing;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function sections(): JsonResponse
    {
        return response()->json(Section::where('is_active', true)->orderBy('sort_order')->paginate(30));
    }

    public function section(Section $section): JsonResponse
    {
        abort_unless($section->is_active, 404);

        return response()->json([
            'data' => $section->load([
                'categories' => fn ($query) => $query->where('is_active', true)->with([
                    'children' => fn ($children) => $children->where('is_active', true),
                ]),
            ]),
        ]);
    }

    public function editions(): JsonResponse
    {
        return response()->json(NewspaperEdition::where('status', 'published')->with('pages')->latest('edition_date')->paginate(20));
    }

    public function edition(NewspaperEdition $edition): JsonResponse
    {
        abort_unless($edition->status === 'published', 404);

        return response()->json(['data' => $edition->load('pages')]);
    }

    public function sports(): JsonResponse
    {
        return response()->json(Sport::with('competitions')->paginate(30));
    }

    public function competitions(): JsonResponse
    {
        return response()->json(Competition::with(['sport', 'seasons'])->paginate(30));
    }

    public function matches(): JsonResponse
    {
        return response()->json(SportsMatch::with(['season.competition', 'homeTeam', 'awayTeam'])->orderByDesc('scheduled_at')->paginate(30));
    }

    public function standings(): JsonResponse
    {
        return response()->json(Standing::with(['season', 'team'])->orderByDesc('points')->paginate(50));
    }
}

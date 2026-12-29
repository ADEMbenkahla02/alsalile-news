<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\MediaEditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('media.read'), 403);

        $media = Media::query()
            ->when(! $request->user()->isEditorInChief(), fn ($query) => $query->where('uploaded_by', $request->user()->id))
            ->latest()
            ->paginate(30);

        return response()->json($media);
    }

    public function store(Request $request, MediaEditor $mediaEditor): JsonResponse
    {
        abort_unless($request->user()->hasPermission('media.create'), 403);
        $media = $mediaEditor->upload($request, $request->user());

        return response()->json(['data' => $media], 201);
    }

    public function update(Request $request, Media $media, MediaEditor $mediaEditor): JsonResponse
    {
        return response()->json(['data' => $mediaEditor->update($request, $media, $request->user())]);
    }
}

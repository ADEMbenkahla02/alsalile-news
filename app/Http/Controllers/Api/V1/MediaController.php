<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMediaUpload;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('media.read'), 403);

        return response()->json(Media::where('uploaded_by', $request->user()->id)->latest()->paginate(30));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('media.create'), 403);
        $data = $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,mp4,mp3,pdf', 'max:20480'], 'alt_text' => ['nullable', 'string', 'max:255'], 'caption' => ['nullable', 'string', 'max:2000']]);
        $file = $data['file'];
        $path = $file->store('media/'.now()->format('Y/m'), 'public');
        $media = Media::create(['uploaded_by' => $request->user()->id, 'disk' => 'public', 'path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(), 'size_bytes' => $file->getSize(), 'alt_text' => $data['alt_text'] ?? null, 'caption' => $data['caption'] ?? null]);
        ProcessMediaUpload::dispatch($media->id);

        return response()->json(['data' => $media], 201);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaDeliveryController extends Controller
{
    private const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'audio/mpeg',
        'image/avif',
        'image/gif',
        'image/jpeg',
        'image/png',
        'image/webp',
        'video/mp4',
        'video/webm',
    ];

    public function publicArticleMedia(Article $article, Media $media): StreamedResponse
    {
        abort_unless(
            $article->status === 'published' && $article->media()->whereKey($media->id)->exists(),
            404,
        );

        return $this->stream($media, 'public');
    }

    public function editorialMedia(Request $request, Media $media): StreamedResponse
    {
        abort_unless(
            $request->user()->hasPermission('media.read') &&
                ($request->user()->isEditorInChief() || $media->uploaded_by === $request->user()->id),
            403,
        );

        return $this->stream($media, 'private');
    }

    private function stream(Media $media, string $visibility): StreamedResponse
    {
        abort_unless(in_array($media->mime_type, self::ALLOWED_MIME_TYPES, true), 404);

        $disk = Storage::disk($media->disk);
        abort_unless($disk->exists($media->path), 404);

        $stream = $disk->readStream($media->path);
        abort_unless(is_resource($stream), 404);

        $disposition = in_array($media->mime_type, ['application/pdf'], true) ? 'attachment' : 'inline';

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Cache-Control' => $visibility === 'public' ? 'public, max-age=300' : 'private, no-store',
            'Content-Disposition' => $disposition,
            'Content-Length' => (string) $disk->size($media->path),
            'Content-Type' => $media->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

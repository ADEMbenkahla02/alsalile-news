<?php

namespace App\Jobs;

use App\Models\Media;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ProcessMediaUpload implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $mediaId) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $media = Media::findOrFail($this->mediaId);
        $disk = Storage::disk($media->disk);
        if (! $disk->exists($media->path)) {
            throw new RuntimeException('Uploaded media file is missing from its storage disk.');
        }
        $media->update([
            'size_bytes' => $disk->size($media->path),
            'mime_type' => $disk->mimeType($media->path) ?: $media->mime_type,
        ]);

        if (! str_starts_with($media->mime_type, 'image/')) {
            return;
        }

        if (! function_exists('imagecreatefromstring')) {
            Log::info('Image derivatives skipped because GD is unavailable.', ['media_id' => $media->id]);

            return;
        }

        $image = @imagecreatefromstring($disk->get($media->path));
        if ($image === false) {
            throw new RuntimeException('Uploaded image could not be decoded for safe derivative generation.');
        }

        $updated = [];
        if (function_exists('imagewebp')) {
            ob_start();
            $encoded = imagewebp($image, null, 85);
            $contents = ob_get_clean();
            if (! $encoded || ! is_string($contents) || $contents === '') {
                imagedestroy($image);
                throw new RuntimeException('WebP derivative could not be encoded.');
            }
            $webpPath = preg_replace('/\.[^.]+$/', '.webp', $media->path);
            if (! is_string($webpPath) || ! $disk->put($webpPath, $contents)) {
                imagedestroy($image);
                throw new RuntimeException('WebP derivative could not be stored.');
            }
            $updated['webp_path'] = $webpPath;
        }

        if (function_exists('imageavif')) {
            ob_start();
            $encoded = imageavif($image, null, 60);
            $contents = ob_get_clean();
            if (! $encoded || ! is_string($contents) || $contents === '') {
                imagedestroy($image);
                throw new RuntimeException('AVIF derivative could not be encoded.');
            }
            $avifPath = preg_replace('/\.[^.]+$/', '.avif', $media->path);
            if (! is_string($avifPath) || ! $disk->put($avifPath, $contents)) {
                imagedestroy($image);
                throw new RuntimeException('AVIF derivative could not be stored.');
            }
            $updated['avif_path'] = $avifPath;
        }

        imagedestroy($image);
        if ($updated !== []) {
            $media->update($updated);
        }

        Log::info('Media upload verified.', ['media_id' => $media->id]);
    }
}

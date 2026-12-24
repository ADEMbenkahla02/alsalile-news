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
        Log::info('Media upload verified.', ['media_id' => $media->id]);
    }
}

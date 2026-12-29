<?php

namespace App\Services;

use App\Jobs\ProcessMediaUpload;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class MediaEditor
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function upload(Request $request, User $user): Media
    {
        abort_unless($user->hasPermission('media.create'), 403);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,avif,gif,mp4,webm,mp3,pdf', 'extensions:jpg,jpeg,png,webp,avif,gif,mp4,webm,mp3,pdf', 'max:20480'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:2000'],
            'credit' => ['nullable', 'string', 'max:1000'],
        ]);
        $file = $data['file'];
        $mimeType = $file->getMimeType();
        $dimensions = null;
        if (str_starts_with($mimeType, 'image/')) {
            $dimensions = @getimagesize($file->getRealPath());
            if ($dimensions === false) {
                throw ValidationException::withMessages(['file' => ['Le fichier image est invalide.']]);
            }

            if ($dimensions[0] > 10000 || $dimensions[1] > 10000 || $dimensions[0] * $dimensions[1] > 40000000) {
                throw ValidationException::withMessages(['file' => ['Les dimensions de l’image dépassent la limite autorisée.']]);
            }
        }

        $disk = config('filesystems.media_disk', 'public');
        $diskConfiguration = config('filesystems.disks.'.$disk);
        if (! is_array($diskConfiguration) || ($diskConfiguration['visibility'] ?? 'private') !== 'private') {
            throw new RuntimeException('Les médias éditoriaux doivent être stockés sur un disque privé.');
        }

        $path = $file->store('media/'.now()->format('Y/m'), $disk);
        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Uploaded media could not be stored.');
        }

        try {
            $media = DB::transaction(function () use ($data, $file, $mimeType, $dimensions, $path, $disk, $user, $request): Media {
                $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                $media = Media::create([
                    'uploaded_by' => $user->id,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => Str::limit($originalName, 255, ''),
                    'mime_type' => $mimeType,
                    'size_bytes' => $file->getSize(),
                    'width' => $dimensions[0] ?? null,
                    'height' => $dimensions[1] ?? null,
                    'alt_text' => $data['alt_text'] ?? null,
                    'caption' => $data['caption'] ?? null,
                    'credit' => $data['credit'] ?? null,
                ]);
                $this->auditLogger->log('media.uploaded', $media, null, null, $media->only(['original_name', 'mime_type', 'size_bytes']), $request);

                return $media;
            });
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception;
        }

        ProcessMediaUpload::dispatch($media->id);

        return $media;
    }

    public function update(Request $request, Media $media, User $user): Media
    {
        abort_unless(
            $user->hasPermission('media.update') &&
                ($user->isEditorInChief() || $media->uploaded_by === $user->id),
            403,
        );
        $data = $request->validate([
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'credit' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $oldValues = $media->only(array_keys($data));
        $media->update($data);
        $this->auditLogger->log('media.updated', $media, null, $oldValues, $media->only(array_keys($data)), $request);

        return $media->refresh();
    }
}

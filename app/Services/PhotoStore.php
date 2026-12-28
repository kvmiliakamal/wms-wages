<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Handles private image validation, storage, serving, and safe cleanup.
 */
final class PhotoStore
{
    private const MAX_BYTES = 1_800_000;
    private const MAX_DIMENSION = 4000;

    public static function decodeBase64(string $dataUri, string $field): array
    {
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#D', $dataUri, $matches)) {
            throw ValidationException::withMessages([$field => 'Choose a JPEG, PNG or WebP image.']);
        }

        $bytes = base64_decode($matches[2], true);
        $info = $bytes === false ? false : @getimagesizefromstring($bytes);

        $valid = $info
            && strlen($bytes) <= self::MAX_BYTES
            && in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            && $info['mime'] === 'image/' . $matches[1]
            && $info[0] <= self::MAX_DIMENSION
            && $info[1] <= self::MAX_DIMENSION;

        if (!$valid) {
            throw ValidationException::withMessages([
                $field => 'Use a valid JPEG, PNG or WebP image up to 1.8 MB and 4000×4000 pixels.',
            ]);
        }

        return [
            'bytes' => $bytes,
            'mime' => $info['mime'],
            'extension' => $matches[1],
        ];
    }

    public static function put(array $decoded, string $folder): string
    {
        $path = trim($folder, '/') . '/' . Str::uuid() . '.' . $decoded['extension'];
        if (!Storage::disk('local')->put($path, $decoded['bytes'])) {
            throw new \RuntimeException('Unable to store image.');
        }

        return $path;
    }

    public static function fileResponse(string $path, string $mime)
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function deleteQuietly(?string $path): void
    {
        if (!$path) {
            return;
        }

        try {
            Storage::disk('local')->delete($path);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function deleteMany(iterable $paths): void
    {
        foreach ($paths as $path) {
            self::deleteQuietly($path);
        }
    }
}

<?php

namespace App\Domain\MasterData\Services;

use App\Models\MediaFile;
use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Local-driver image storage (presigned-ready seam: swap store()/variants
 * for an S3 implementation when the CDN account exists).
 * Variants: sm/md/lg widths via GD — no Imagick dependency on XAMPP.
 */
class MediaService
{
    private const MAX_BYTES = 8 * 1024 * 1024;

    /** @var array<string, int> */
    private const VARIANT_WIDTHS = ['sm' => 320, 'md' => 768, 'lg' => 1280];

    /** @var list<string> */
    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public function store(UploadedFile $file, ?User $actor = null): MediaFile
    {
        if (! in_array($file->getMimeType(), self::IMAGE_MIMES, true)) {
            throw ValidationException::withMessages([
                'file' => ['Only JPEG, PNG, WebP or GIF images are accepted.'],
            ]);
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'file' => ['Images must be 8 MB or smaller.'],
            ]);
        }

        $disk = 'public';
        $uuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $path = "media/{$uuid}.{$ext}";

        Storage::disk($disk)->putFileAs('media', $file, "{$uuid}.{$ext}");

        [$width, $height] = getimagesize($file->getRealPath()) ?: [null, null];
        $context = app(CompanyContext::class);

        $media = new MediaFile([
            'uuid' => $uuid,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => (string) $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
            'width' => $width,
            'height' => $height,
            'branch_id' => $context->branchId(),
            'created_by' => $actor?->id,
        ]);
        $media->save();

        $media->variants = $this->makeVariants($media, $file->getRealPath());
        if ($media->variants !== null) {
            $media->save();
        }

        return $media;
    }

    /** @return array<string, string>|null */
    private function makeVariants(MediaFile $media, string $sourcePath): ?array
    {
        if (! extension_loaded('gd') || $media->width === null || $media->mime === 'image/gif') {
            return null;
        }

        $image = match ($media->mime) {
            'image/jpeg' => imagecreatefromjpeg($sourcePath),
            'image/png' => imagecreatefrompng($sourcePath),
            'image/webp' => imagecreatefromwebp($sourcePath),
            default => false,
        };
        if ($image === false) {
            return null;
        }

        $variants = [];
        foreach (self::VARIANT_WIDTHS as $key => $targetWidth) {
            if ($media->width <= $targetWidth) {
                continue;
            }
            $targetHeight = max(1, (int) round(($media->height ?? $targetWidth) * $targetWidth / $media->width));
            $thumb = imagecreatetruecolor($targetWidth, $targetHeight);
            imagecopyresampled($thumb, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $media->width, (int) $media->height);

            $variantPath = str_replace('.', "-{$key}.", $media->path);
            $buffer = fopen('php://temp', 'rb+');
            if ($buffer === false) {
                imagedestroy($thumb);

                continue;
            }
            imagejpeg($thumb, $buffer, 85);
            rewind($buffer);
            $contents = stream_get_contents($buffer);
            fclose($buffer);
            if ($contents !== false) {
                Storage::disk($media->disk)->put($variantPath, $contents);
            }
            imagedestroy($thumb);

            $variants[$key] = $variantPath;
        }
        imagedestroy($image);

        return $variants === [] ? null : $variants;
    }
}

<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores uploaded images directly inside public/images/<folder>/ so every uploaded
 * image stays static inside public/images and travels cleanly when zipped.
 */
class PublicImageUploader
{
    public static function save(UploadedFile $file, string $folder, ?string $prefix = null): string
    {
        $folder = trim($folder, '/');
        $targetDir = public_path('images/' . $folder);
        File::ensureDirectoryExists($targetDir);

        $ext = $file->extension() ?: $file->getClientOriginalExtension() ?: 'png';
        $filename = ($prefix ? $prefix . '-' : '') . Str::uuid()->toString() . '.' . $ext;
        $file->move($targetDir, $filename);

        return 'images/' . $folder . '/' . $filename;
    }

    public static function deleteIfUploaded(?string $path, string $folder): void
    {
        if (!$path) {
            return;
        }

        $folder = trim($folder, '/');

        if (str_starts_with($path, "images/{$folder}/")) {
            $fullPath = public_path($path);
            if (File::exists($fullPath)) {
                File::delete($fullPath);
            }
            return;
        }

        // Clean up legacy files previously uploaded under storage/app/public/<folder>/
        if (str_starts_with($path, "{$folder}/")) {
            Storage::disk('public')->delete($path);
        }
    }
}

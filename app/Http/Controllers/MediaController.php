<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaController extends Controller
{
    public function show(string $path): BinaryFileResponse
    {
        $cleanPath = ltrim(str_replace(['..', '\\'], ['', '/'], $path), '/');

        $allowedPrefixes = ['products/', 'subcategories/', 'banners/', 'brands/'];
        $allowed = false;
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($cleanPath, $prefix)) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            abort(404);
        }

        if (!Storage::disk('public')->exists($cleanPath)) {
            abort(404);
        }

        $fullPath = Storage::disk('public')->path($cleanPath);

        return response()->file($fullPath, [
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

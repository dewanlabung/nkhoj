<?php

namespace App\Domains\Blog\Concerns;

use Illuminate\Support\Facades\File;

trait DeletesStoryMedia
{
    private function deleteStoryMedia(string $mediaUrl): void
    {
        // Handle /uploads/ URLs (images processed via saveOptimizedThumbnail)
        if (str_starts_with($mediaUrl, '/uploads/')) {
            $path = public_path(ltrim($mediaUrl, '/'));
            if (File::exists($path)) {
                try {
                    File::delete($path);
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::warning("Failed to delete story media: {$path}", ['error' => $e->getMessage()]);
                }
            }
        }
        // Handle /storage/ URLs (videos uploaded via store())
        elseif (str_contains($mediaUrl, '/storage/')) {
            $path = storage_path('app/public/' . ltrim(str_replace('/storage/', '', $mediaUrl), '/'));
            if (File::exists($path)) {
                try {
                    File::delete($path);
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::warning("Failed to delete story media: {$path}", ['error' => $e->getMessage()]);
                }
            }
        }
    }
}

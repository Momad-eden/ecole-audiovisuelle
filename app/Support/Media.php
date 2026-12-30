<?php

namespace App\Support;

use App\Models\MediaAsset;
use Illuminate\Support\Facades\Storage;

final class Media
{
    public static function url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : Storage::disk('public')->url($path);
    }

    /**
     * Sans description propre, l'image prend celle de la médiathèque ; le crédit (photographe) vient de la médiathèque.
     *
     * @return array{url: string, alt: string, credit: ?string}|null
     */
    public static function image(?string $path, ?string $alt = null): ?array
    {
        $url = self::url($path);
        if (! $url) {
            return null;
        }
        $library = str_starts_with((string) $path, 'http') ? null : MediaAsset::details((string) $path);

        return ['url' => $url, 'alt' => filled($alt) ? (string) $alt : (string) ($library['alt'] ?? ''), 'credit' => $library['credit'] ?? null];
    }
}

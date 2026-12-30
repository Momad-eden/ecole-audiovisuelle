<?php

namespace App\Models;

use App\Models\Concerns\RevalidatesFrontend;
use App\Support\Media;
use Illuminate\Database\Eloquent\Model;

/**
 * Un fichier de la médiathèque (disque public). Le texte alternatif et le crédit saisis ici servent partout où
 * l'image est utilisée sans description propre.
 *
 * @property string $path
 * @property string $kind
 */
class MediaAsset extends Model
{
    use RevalidatesFrontend;

    public const KINDS = ['image' => 'Image', 'video' => 'Vidéo', 'audio' => 'Son', 'document' => 'Document'];

    protected $fillable = ['path', 'kind', 'mime', 'size', 'width', 'height', 'title', 'alt', 'credit'];

    protected $casts = ['size' => 'integer', 'width' => 'integer', 'height' => 'integer'];

    /** @var array<string, array{alt: ?string, credit: ?string}>|null */
    private static ?array $details = null;

    protected static function booted(): void
    {
        $forget = fn () => self::$details = null;
        static::saved($forget);
        static::deleted($forget);
    }

    public static function kindOf(?string $mime): string
    {
        return match (true) {
            str_starts_with((string) $mime, 'image/') => 'image',
            str_starts_with((string) $mime, 'video/') => 'video',
            str_starts_with((string) $mime, 'audio/') => 'audio',
            default => 'document',
        };
    }

    /** Texte alternatif et crédit d'un fichier, lus en une requête pour toute la réponse de l'API. */
    public static function details(string $path): ?array
    {
        self::$details ??= static::query()
            ->where(fn ($q) => $q->whereNotNull('alt')->orWhereNotNull('credit'))
            ->get(['path', 'alt', 'credit'])
            ->mapWithKeys(fn (self $asset) => [$asset->path => ['alt' => $asset->alt, 'credit' => $asset->credit]])
            ->all();

        return self::$details[$path] ?? null;
    }

    public function url(): ?string
    {
        return Media::url($this->path);
    }

    public function label(): string
    {
        return $this->title ?: basename($this->path);
    }
}

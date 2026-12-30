<?php

namespace App\Services;

use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Médiathèque centrale : inscrit les fichiers du disque public et retrouve où chacun est utilisé. */
class MediaLibrary
{
    /** Dossiers jamais inscrits : fichiers temporaires, pages d'essai des tests de bout en bout, photos d'étudiants (données personnelles). */
    private const IGNORED = ['livewire-tmp/', 'pages/essai-heros/', 'pages/essai-domaines/', 'students/', '.'];

    /** Tables où un chemin de fichier n'est pas un usage (journaux techniques, file d'attente, la médiathèque elle-même). */
    private const NOT_USAGES = ['media_assets', 'migrations', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions',
        'password_reset_tokens', 'personal_access_tokens', 'notifications', 'translations', 'activity_log', 'audit_logs'];

    private const TABLE_LABELS = ['pages' => 'Page', 'page_revisions' => 'Ancienne version de page', 'news' => 'Actualité',
        'artworks' => 'Réalisation', 'productions' => 'Morceau du studio', 'programs' => 'Formation', 'rooms' => 'Univers',
        'places' => 'Lieu', 'partners' => 'Partenaire', 'menu_items' => 'Menu', 'settings' => 'Paramètres du site',
        'equipment_items' => 'Matériel', 'rental_packs' => 'Pack', 'services' => 'Service', 'agenda_events' => 'Agenda',
        'exhibitions' => 'Exposition', 'tracks' => 'Filière'];

    public function ignores(string $path): bool
    {
        return collect(self::IGNORED)->contains(fn (string $prefix) => str_starts_with($path, $prefix) || str_contains($path, '/.'));
    }

    /** Inscrit (ou complète) la fiche d'un fichier du disque public ; null si le fichier n'existe pas. */
    public function register(string $path, ?string $originalName = null): ?MediaAsset
    {
        $disk = Storage::disk('public');
        if ($path === '' || $this->ignores($path) || ! $disk->exists($path)) {
            return null;
        }

        $asset = MediaAsset::firstOrNew(['path' => $path]);
        $mime = $disk->mimeType($path) ?: null;
        $asset->fill(['mime' => $mime, 'kind' => MediaAsset::kindOf($mime), 'size' => (int) $disk->size($path)]);
        if ($asset->kind === 'image') {
            $size = @getimagesize($disk->path($path));
            $asset->fill(['width' => $size[0] ?? null, 'height' => $size[1] ?? null]);
        }
        $asset->title ??= Str::of(pathinfo($originalName ?: $path, PATHINFO_FILENAME))->replace(['-', '_'], ' ')->squish()->limit(120, '')->ucfirst()->toString();
        if ($asset->isDirty()) {
            $asset->save();
        }

        return $asset;
    }

    /** Inscrit tous les fichiers déjà présents sur le disque public ; renvoie le nombre de nouvelles fiches. */
    public function sync(): int
    {
        $known = MediaAsset::pluck('path')->flip();
        $added = 0;
        foreach (Storage::disk('public')->allFiles() as $path) {
            if (! isset($known[$path]) && $this->register($path)) {
                $added++;
            }
        }

        return $added;
    }

    /**
     * Où le fichier est utilisé : toutes les colonnes de texte de la base sont parcourues, blocs des pages compris
     * (le chemin y est parfois écrit avec des barres obliques échappées).
     *
     * @return list<string>
     */
    public function usages(string $path, int $limit = 20): array
    {
        $needles = array_unique([$path, str_replace('/', '\/', $path)]);
        $found = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, self::NOT_USAGES, true)) {
                continue;
            }
            $columns = collect(Schema::getColumns($table));
            $textColumns = $columns->filter(fn (array $c) => preg_match('/char|text|json|clob/i', (string) $c['type_name']))->pluck('name');
            if ($textColumns->isEmpty()) {
                continue;
            }
            $names = $columns->pluck('name');
            $labelColumn = collect(['title', 'name', 'label', 'school_name', 'slug'])->first(fn (string $c) => $names->contains($c));

            try {
                $rows = DB::table($table)
                    ->where(function ($query) use ($textColumns, $needles) {
                        foreach ($textColumns as $column) {
                            foreach ($needles as $needle) {
                                $query->orWhereRaw($query->getGrammar()->wrap($column)." LIKE ? ESCAPE '!'", ['%'.$this->escapeLike($needle).'%']);
                            }
                        }
                    })
                    ->limit($limit)
                    ->get(array_values(array_filter([$names->contains('id') ? 'id' : null, $labelColumn])));
            } catch (Throwable) {
                continue;
            }

            foreach ($rows as $row) {
                $label = self::TABLE_LABELS[$table] ?? Str::headline($table);
                $name = $labelColumn ? $this->readable($row->{$labelColumn}) : null;
                $found[] = $name ? "{$label} : {$name}" : $label.(isset($row->id) ? " n° {$row->id}" : '');
            }
            if (count($found) >= $limit) {
                break;
            }
        }

        return array_values(array_unique(array_slice($found, 0, $limit)));
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /** Titres traduisibles stockés en JSON ({"fr": …}) : la version française. */
    private function readable(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $decoded = json_decode($value, true);

        return Str::limit(is_array($decoded) ? (string) ($decoded['fr'] ?? reset($decoded)) : $value, 80);
    }
}

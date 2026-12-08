<?php

namespace App\Support;

use finfo;
use Illuminate\Http\UploadedFile;

/**
 * Fichier envoyé dans l'admin : refusé si un navigateur pourrait l'exécuter (SVG, HTML, scripts).
 * Les fichiers publics sont servis sur le même domaine que l'admin : un SVG piégé y agirait au nom de qui l'ouvre.
 * Le contenu réel est examiné, pas seulement le nom (un SVG renommé en .png est refusé).
 */
final class SafeUpload
{
    private const FORBIDDEN_EXTENSIONS = ['svg', 'svgz', 'html', 'htm', 'xhtml', 'xml', 'js', 'mjs', 'php', 'phtml', 'phar'];

    private const FORBIDDEN_TYPES = [
        'image/svg+xml', 'text/html', 'application/xhtml+xml', 'text/xml', 'application/xml',
        'text/javascript', 'application/javascript', 'text/x-php', 'application/x-php', 'application/x-httpd-php',
    ];

    public static function passes(mixed $file): bool
    {
        if (! $file instanceof UploadedFile || ! $file->getRealPath()) {
            return false;
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $sniffed = (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';

        return ! in_array($extension, self::FORBIDDEN_EXTENSIONS, true) && ! in_array($sniffed, self::FORBIDDEN_TYPES, true);
    }
}

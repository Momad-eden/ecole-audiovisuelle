<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Requête du site Next.js lui-même (lecture de l'API depuis le serveur).
 * Toutes ses requêtes portent l'adresse du serveur : elles ne passent pas par la limite de débit des navigateurs.
 * Preuve : l'en-tête X-Frontend-Secret porte le secret partagé avec le site (FRONTEND_REVALIDATE_SECRET).
 */
final class FrontendRequest
{
    public const HEADER = 'X-Frontend-Secret';

    public static function isTrusted(Request $request): bool
    {
        $secret = (string) config('services.frontend.revalidate_secret');
        $given = (string) $request->header(self::HEADER);

        return $secret !== '' && $given !== '' && hash_equals($secret, $given);
    }
}

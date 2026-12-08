<?php

namespace App\Support;

/**
 * Téléphones au format de la maison : `+221 7X XXX XX XX` pour le Sénégal, `+` et chiffres pour l'étranger.
 * Un même numéro s'écrit ainsi toujours de la même façon : recherches et dédoublonnage fiables.
 */
final class Phone
{
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $digits = (string) preg_replace('/\D+/', '', $value);
        $international = str_starts_with(ltrim($value, '( '), '+') || str_starts_with($digits, '00');
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (! $international && strlen($digits) === 9) {
            $digits = '221'.$digits;
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '221')) {
            return sprintf('+221 %s %s %s %s', substr($digits, 3, 2), substr($digits, 5, 3), substr($digits, 8, 2), substr($digits, 10, 2));
        }

        // Numéro étranger avec indicatif : chiffres seuls ; sinon (ambigu), tel que saisi.
        return $international && $digits !== '' ? '+'.$digits : $value;
    }
}

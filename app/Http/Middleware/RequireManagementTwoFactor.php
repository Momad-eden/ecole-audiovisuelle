<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * Double authentification obligatoire pour la direction et la gestion (caisse, pièces d'identité des candidats).
 * Les autres rôles peuvent l'activer dans « Mon profil » ; elle ne leur est pas imposée.
 */
class RequireManagementTwoFactor extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! Filament::auth()->user()?->hasRole(UserRole::DIRECTEUR, UserRole::GESTIONNAIRE)) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}

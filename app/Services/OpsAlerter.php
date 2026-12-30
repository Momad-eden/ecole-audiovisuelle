<?php

namespace App\Services;

use App\Notifications\OpsAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Prévient la personne d'astreinte, au plus une fois par heure pour un même problème. */
class OpsAlerter
{
    /** @param  list<string>  $lines */
    public function alert(string $key, string $subject, array $lines): void
    {
        $to = config('services.alerts.email');
        if (blank($to)) {
            return;
        }

        try {
            if (Cache::add("ops-alert:{$key}", true, now()->addHour())) {
                Notification::route('mail', $to)->notifyNow(new OpsAlert($subject, $lines));
            }
        } catch (Throwable) {
            // Une alerte ne doit jamais aggraver la panne : le journal (storage/logs) fait foi.
        }
    }

    public function exception(Throwable $e): void
    {
        $this->alert('exception:'.sha1($e::class.$e->getFile().$e->getLine()), 'Erreur : '.class_basename($e), [
            $e->getMessage(),
            "Fichier : {$e->getFile()}, ligne {$e->getLine()}",
            'Adresse : '.(app()->runningInConsole() ? 'commande ou tâche de fond' : request()->fullUrl()),
            'Détails dans storage/logs. Prochaine alerte pour la même erreur dans une heure au plus tôt.',
        ]);
    }
}

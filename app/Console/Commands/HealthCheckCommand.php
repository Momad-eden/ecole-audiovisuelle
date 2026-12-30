<?php

namespace App\Console\Commands;

use App\Services\OpsAlerter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Contrôle planifié (toutes les 15 minutes) : tâches échouées et file d'attente arrêtée. */
class HealthCheckCommand extends Command
{
    protected $signature = 'emsi:health';

    protected $description = 'Vérifie les tâches de fond et prévient la personne d\'astreinte en cas de panne';

    public function handle(OpsAlerter $alerter): int
    {
        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subMinutes(16))->orderByDesc('failed_at')->get(['queue', 'exception']);
        if ($failed->isNotEmpty()) {
            $alerter->alert('failed-jobs', "{$failed->count()} tâche(s) de fond en échec", [
                'Traductions, e-mails ou formes d\'onde ont échoué ces 15 dernières minutes.',
                'Dernière erreur : '.Str::limit(Str::before((string) $failed->first()->exception, "\n"), 300),
                'Relancer après correction : php artisan queue:retry all',
            ]);
        }

        $oldest = config('queue.default') === 'database'
            ? DB::table('jobs')->whereNull('reserved_at')->min('available_at')
            : null;
        $stalled = $oldest !== null && (int) $oldest < now()->subMinutes(15)->getTimestamp();
        if ($stalled) {
            $alerter->alert('queue-stalled', 'La file d\'attente ne tourne plus', [
                'Une tâche attend depuis plus de 15 minutes : le service emsi-queue est sans doute arrêté.',
                'Vérifier : sudo systemctl status emsi-queue ; relancer : sudo systemctl restart emsi-queue',
            ]);
        }

        $this->info($failed->isEmpty() && ! $stalled ? 'Tout va bien.' : 'Problème signalé à la personne d\'astreinte.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Durée de conservation (loi sénégalaise n° 2008-12) : les pièces justificatives des candidatures refusées,
 * retirées ou supprimées sont effacées après la durée fixée dans Paramètres du site (12 mois par défaut).
 * La fiche reste (nom, historique, décision) ; seuls les fichiers (pièces d'identité, diplômes…) disparaissent.
 */
class PurgeApplicationDocumentsCommand extends Command
{
    protected $signature = 'emsi:purge-candidatures {--dry-run : compter sans rien effacer}';

    protected $description = 'Efface les pièces des candidatures closes au-delà de la durée de conservation';

    public function handle(): int
    {
        $months = (int) Setting::current()->retention_months;
        if ($months < 1) {
            $this->info('Durée de conservation non fixée : rien n\'est effacé.');

            return self::SUCCESS;
        }

        $cutoff = now()->subMonths($months);
        $applications = Application::withTrashed()
            ->where(fn ($q) => $q->whereIn('status', [ApplicationStatus::REJECTED, ApplicationStatus::WITHDRAWN])->orWhereNotNull('deleted_at'))
            ->where('updated_at', '<', $cutoff)
            ->get()
            ->filter(fn (Application $application) => ! empty($application->documents));

        if ($this->option('dry-run')) {
            $this->info("{$applications->count()} candidature(s) dont les pièces seraient effacées (plus de {$months} mois).");

            return self::SUCCESS;
        }

        foreach ($applications as $application) {
            $disk = Storage::disk('local');
            collect($application->documents)->pluck('path')->filter()->each(fn (string $path) => $disk->delete($path));
            $disk->deleteDirectory("applications/{$application->uuid}");

            $application->forceFill(['documents' => []])->saveQuietly();
            $application->events()->create([
                'type' => 'note',
                'comment' => "Pièces justificatives effacées automatiquement (durée de conservation : {$months} mois).",
            ]);
        }

        $this->info("{$applications->count()} candidature(s) : pièces effacées.");

        return self::SUCCESS;
    }
}

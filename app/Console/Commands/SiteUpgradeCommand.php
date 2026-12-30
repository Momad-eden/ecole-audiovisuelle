<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;

/**
 * Une seule commande pour mettre le contenu d'une base existante au niveau du site actuel (après « php artisan migrate ») :
 * enchaîne, si besoin, emsi:site-v2, emsi:impact-live, emsi:site-v3 puis emsi:site-v4. Toutes sont relançables sans perte ;
 * une base déjà au niveau du site des trois domaines ne refait que les liens et la page EMSI.
 */
class SiteUpgradeCommand extends Command
{
    protected $signature = 'emsi:mise-a-niveau {--home : Remplacer aussi l\'accueil par le triptyque des trois lieux (première mise à niveau seulement)}';

    protected $description = 'Met le contenu d\'une base existante au niveau du site actuel (enchaîne les mises à niveau nécessaires)';

    public function handle(): int
    {
        $steps = (int) (Setting::current()->site_version ?? 0) >= 4
            ? [['emsi:site-v4', []]]
            : [['emsi:site-v2', []], ['emsi:impact-live', []], ['emsi:site-v3', []], ['emsi:site-v4', $this->option('home') ? ['--home' => true] : []]];
        $steps[] = ['emsi:mediatheque', []];

        foreach ($steps as [$command, $options]) {
            $this->line("→ {$command}");
            if ($this->call($command, $options) !== self::SUCCESS) {
                $this->error("Échec de {$command} : la mise à niveau s'arrête là (les étapes précédentes sont faites, la commande est relançable).");

                return self::FAILURE;
            }
        }

        $this->info('Contenu à jour. Pour préparer la mise en avant du campus de Dakar (en brouillon) : php artisan emsi:campus-dakar');

        return self::SUCCESS;
    }
}

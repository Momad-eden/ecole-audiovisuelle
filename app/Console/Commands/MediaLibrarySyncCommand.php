<?php

namespace App\Console\Commands;

use App\Services\MediaLibrary;
use Illuminate\Console\Command;

/** Inscrit dans la médiathèque les fichiers déjà présents sur le disque public (relançable sans risque). */
class MediaLibrarySyncCommand extends Command
{
    protected $signature = 'emsi:mediatheque';

    protected $description = 'Inscrit dans la médiathèque les images, vidéos, sons et documents déjà présents sur le site';

    public function handle(MediaLibrary $library): int
    {
        $added = $library->sync();
        $this->info($added ? "{$added} fichier(s) ajouté(s) à la médiathèque." : 'La médiathèque est à jour.');

        return self::SUCCESS;
    }
}

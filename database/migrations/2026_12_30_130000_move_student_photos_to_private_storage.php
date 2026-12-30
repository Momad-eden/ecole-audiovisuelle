<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Photos d'étudiants (données personnelles) : du disque public, joignable par son adresse, au disque privé.
 * Un fichier n'est retiré de son ancien emplacement qu'une fois sa copie vérifiée (même taille).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('public', 'local');
    }

    public function down(): void
    {
        $this->move('local', 'public');
    }

    private function move(string $from, string $to): void
    {
        $source = Storage::disk($from);
        $target = Storage::disk($to);

        foreach ($source->allFiles('students') as $path) {
            if (! $target->exists($path)) {
                $target->writeStream($path, $source->readStream($path));
            }
            if ($target->size($path) === $source->size($path)) {
                $source->delete($path);
            }
        }
    }
};

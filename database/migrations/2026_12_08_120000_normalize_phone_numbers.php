<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Met au format unique « +221 7X XXX XX XX » les numéros déjà enregistrés,
 * pour que le dédoublonnage des étudiants les reconnaisse.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'students' => ['phone'],
        'applications' => ['phone', 'whatsapp'],
        'contact_messages' => ['phone'],
        'booking_requests' => ['phone'],
        'places' => ['phone', 'whatsapp'],
        'settings' => ['phone', 'whatsapp'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $columns = array_values(array_filter($columns, fn ($column) => Schema::hasColumn($table, $column)));
            if ($columns === []) {
                continue;
            }

            DB::table($table)->select(['id', ...$columns])->orderBy('id')->chunkById(500, function ($rows) use ($table, $columns) {
                foreach ($rows as $row) {
                    $changes = [];
                    foreach ($columns as $column) {
                        $normalized = Phone::normalize($row->{$column});
                        if ($row->{$column} !== null && $normalized !== $row->{$column}) {
                            $changes[$column] = $normalized;
                        }
                    }
                    if ($changes !== []) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            });
        }
    }

    /** Rien à défaire : l'ancienne écriture des numéros n'est pas conservée, le nouveau format reste valable. */
    public function down(): void {}
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Textes des e-mails de décision envoyés aux candidats, et durée de conservation des pièces justificatives. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->json('candidate_mails')->nullable();
            $table->unsignedSmallInteger('retention_months')->default(12);
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['candidate_mails', 'retention_months']);
        });
    }
};

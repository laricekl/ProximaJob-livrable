<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Attestation d'âge minimum (14 ans) recueillie à l'inscription :
     * horodatage de la case cochée, null pour les comptes antérieurs
     * et pour les comptes OAuth (attestation à recueillir avant
     * activation — voir SocialAuthController).
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'age_attested_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('age_attested_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'age_attested_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('age_attested_at');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consentements horodatés (Loi 25 / LCAP) :
 * - terms_accepted_at + terms_version : acceptation des conditions à
 *   l'inscription (candidat, entreprise, OAuth) ;
 * - newsletter_consent_at : consentement exprès à l'infolettre (LCAP) —
 *   NULL = pas d'envoi commercial, retrait = retour à NULL ;
 * - auto_matching_consent_at : opt-in au matching automatique horaire
 *   (défaut OFF : NULL) ;
 * - ai_processing_consent_at : opt-in distinct à l'envoi du CV à un
 *   fournisseur d'IA (DeepSeek/Gemini, transfert hors Québec possible) —
 *   NULL = aucun appel fournisseur, fallback local seulement.
 *
 * Les comptes existants restent à NULL : aucun consentement rétroactif
 * n'est présumé.
 */
return new class extends Migration
{
    /** @var array<string, string> colonne => type */
    private array $columns = [
        'terms_accepted_at' => 'timestamp',
        'terms_version' => 'string',
        'newsletter_consent_at' => 'timestamp',
        'auto_matching_consent_at' => 'timestamp',
        'ai_processing_consent_at' => 'timestamp',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach ($this->columns as $column => $type) {
                if (! Schema::hasColumn('users', $column)) {
                    $table->{$type}($column)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (array_keys($this->columns) as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

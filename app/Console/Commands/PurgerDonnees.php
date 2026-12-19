<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Purge de conservation (planifiée mensuellement, voir routes/console.php).
 *
 * Durées retenues (prudentes, à valider par l'équipe dans la politique
 * de confidentialité) :
 * - notifications : 12 mois après création ;
 * - jetons de réinitialisation de mot de passe : 7 jours (ils expirent
 *   en 60 minutes, on garde une marge d'audit courte) ;
 * - jetons de vérification de courriel : 7 jours (expiration 24 h) ;
 * - sessions : 30 jours d'inactivité ;
 * - jetons d'accès personnels expirés : dès expiration.
 *
 * Comptes inactifs : RAPPORT seulement, aucune suppression automatique
 * (décision d'équipe requise avant toute suppression de compte). Un
 * compte est compté inactif si la dernière connexion date de plus de
 * 24 mois, ou s'il n'y en a jamais eu et que le compte a plus de 24 mois.
 *
 * Commande réelle par défaut ; --dry-run compte sans supprimer.
 * Journalisation : compteurs seulement, aucune donnée personnelle.
 */
class PurgerDonnees extends Command
{
    protected $signature = 'donnees:purger {--dry-run : Compter sans supprimer}';

    protected $description = 'Purge de conservation : notifications > 12 mois, jetons et sessions expirés ; rapport des comptes inactifs (sans suppression)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $now = now();

        $purges = [
            'notifications_12_mois' => ['notifications', fn ($q) => $q->where('created_at', '<', $now->copy()->subMonths(12))],
            'password_reset_tokens_7_jours' => ['password_reset_tokens', fn ($q) => $q->where('created_at', '<', $now->copy()->subDays(7))],
            'email_verifications_7_jours' => ['email_verifications', fn ($q) => $q->where('created_at', '<', $now->copy()->subDays(7))],
            'sessions_30_jours' => ['sessions', fn ($q) => $q->where('last_activity', '<', $now->copy()->subDays(30)->timestamp)],
            'personal_access_tokens_expires' => ['personal_access_tokens', fn ($q) => $q->whereNotNull('expires_at')->where('expires_at', '<', $now)],
        ];

        $counts = [];
        foreach ($purges as $label => [$table, $scope]) {
            if (! Schema::hasTable($table)) {
                $counts[$label] = 0;
                continue;
            }
            $query = $scope(DB::table($table));
            $counts[$label] = $dryRun ? $query->count() : $query->delete();
        }

        // Comptes inactifs : rapport seulement.
        $inactiveThreshold = $now->copy()->subMonths(24);
        $inactiveAccounts = DB::table('users')
            ->whereNull('deleted_at')
            ->where(function ($q) use ($inactiveThreshold) {
                $q->where('last_login_at', '<', $inactiveThreshold->toDateTimeString())
                    ->orWhere(fn ($q2) => $q2->whereNull('last_login_at')
                        ->where('created_at', '<', $inactiveThreshold));
            })
            ->count();
        $counts['comptes_inactifs_24_mois_rapport_seulement'] = $inactiveAccounts;

        Log::info('Purge de conservation des données', [
            'dry_run' => $dryRun,
            'counts' => $counts,
        ]);

        $this->info(($dryRun ? '[simulation] ' : '').'Purge de conservation terminée.');
        foreach ($counts as $label => $count) {
            $this->line("  {$label} : {$count}");
        }
        $this->line('  Comptes inactifs : rapport seulement, aucune suppression automatique.');

        return self::SUCCESS;
    }
}

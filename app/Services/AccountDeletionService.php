<?php

namespace App\Services;

use App\Models\User;
use App\Support\PrivateDocuments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Suppression exhaustive et définitive d'un compte (Loi 25).
 *
 * Remplace l'ancien soft-delete seul, qui laissait survivre toutes les
 * données liées (profil CV, candidatures, fichiers, notifications,
 * abonnements, rôles, jetons) et rendait le courriel inutilisable.
 *
 * Ordre des opérations :
 *  1. inventaire des fichiers (privés et publics) rattachés au compte ;
 *  2. transaction base de données : annulation de l'abonnement actif
 *     (sans remboursement automatique — politique à venir), suppression
 *     explicite de toutes les lignes liées (les cascades FK existent au
 *     schéma mais ne sont pas garanties sur toutes les bases, ex. SQLite),
 *     puis forceDelete() du compte ;
 *  3. suppression des fichiers seulement après le commit, pour ne pas
 *     détruire les documents si la transaction échoue.
 *
 * Pour une entreprise, ses offres disparaissent avec elle, ainsi que les
 * candidatures reçues sur ces offres (leurs lignes et leurs fichiers,
 * devenus orphelins).
 */
class AccountDeletionService
{
    public function delete(User $user): void
    {
        $privateFiles = [];
        $publicFiles = [];

        $entreprise = DB::table('entreprises')->where('user_id', $user->id)->first();
        $offreIds = $entreprise
            ? DB::table('offres')->where('entreprise_id', $entreprise->id)->pluck('id')->all()
            : [];

        // --- Inventaire des fichiers privés ---
        $privateFiles[] = $user->cv;

        // Candidatures du compte + candidatures reçues sur ses offres.
        $postulations = DB::table('postulations')
            ->where('user_id', $user->id)
            ->when($offreIds !== [], fn ($q) => $q->orWhereIn('offre_id', $offreIds))
            ->get(['id', 'cv', 'cover_letter', 'lettre_motivation']);

        foreach ($postulations as $postulation) {
            $privateFiles[] = $postulation->cv;
            $privateFiles[] = $postulation->cover_letter;
            $privateFiles[] = $postulation->lettre_motivation;
        }

        if ($postulations->isNotEmpty() && Schema::hasTable('autres_docs')) {
            foreach (DB::table('autres_docs')->whereIn('id_postulation', $postulations->pluck('id'))->pluck('path') as $path) {
                $privateFiles[] = $path;
            }
        }

        $cvProfileIds = DB::table('cv_profiles')->where('user_id', $user->id)->pluck('id')->all();
        if ($cvProfileIds !== [] && Schema::hasTable('cv_generes')) {
            foreach (DB::table('cv_generes')->whereIn('cv_profile_id', $cvProfileIds)->pluck('chemin_fichier') as $path) {
                $privateFiles[] = $path;
            }
        }

        if ($entreprise && Schema::hasColumn('entreprises', 'extrait_rccm') && ! empty($entreprise->extrait_rccm)) {
            $extrait = (string) $entreprise->extrait_rccm;
            $privateFiles[] = str_contains($extrait, '/') ? $extrait : 'assets/documents/rccm/'.$extrait;
        }

        // --- Inventaire des fichiers publics (photo, logo) ---
        if (! empty($user->profile_photo_path) && $user->profile_photo_path !== 'default.jpg') {
            $photo = (string) $user->profile_photo_path;
            $publicFiles[] = str_contains($photo, '/') ? $photo : 'assets/images/user_pdp/'.$photo;
        }
        if (! empty($user->avatar) && ! str_starts_with((string) $user->avatar, 'http')) {
            $publicFiles[] = (string) $user->avatar;
        }
        if ($entreprise && ! empty($entreprise->logo) && ! str_starts_with((string) $entreprise->logo, 'http')) {
            $publicFiles[] = (string) $entreprise->logo;
        }

        $email = $user->email;
        $userId = $user->id;

        DB::transaction(function () use ($user, $userId, $email, $entreprise, $offreIds, $cvProfileIds) {
            // Abonnement actif : annulé avant suppression, sans
            // remboursement automatique (politique à venir).
            if (Schema::hasTable('user_abonnements')) {
                DB::table('user_abonnements')
                    ->where('user_id', $userId)
                    ->where('status', 'Actif')
                    ->update(['status' => 'Annulé']);
            }

            // Entreprise : offres et tout ce qui s'y rattache.
            if ($offreIds !== []) {
                $postulationIds = DB::table('postulations')->whereIn('offre_id', $offreIds)->pluck('id')->all();
                if ($postulationIds !== [] && Schema::hasTable('autres_docs')) {
                    DB::table('autres_docs')->whereIn('id_postulation', $postulationIds)->delete();
                }
                DB::table('postulations')->whereIn('offre_id', $offreIds)->delete();
                if (Schema::hasTable('job_offer_skills')) {
                    DB::table('job_offer_skills')->whereIn('job_offer_id', $offreIds)->delete();
                }
                if (Schema::hasTable('offre_diplome')) {
                    DB::table('offre_diplome')->whereIn('offre_id', $offreIds)->delete();
                }
                if (Schema::hasTable('cv_generes') && Schema::hasColumn('cv_generes', 'offre_id')) {
                    DB::table('cv_generes')->whereIn('offre_id', $offreIds)->update(['offre_id' => null]);
                }
                DB::table('offres')->whereIn('id', $offreIds)->delete();
            }
            if ($entreprise) {
                DB::table('entreprises')->where('id', $entreprise->id)->delete();
            }

            // Candidatures du compte.
            $ownPostulationIds = DB::table('postulations')->where('user_id', $userId)->pluck('id')->all();
            if ($ownPostulationIds !== [] && Schema::hasTable('autres_docs')) {
                DB::table('autres_docs')->whereIn('id_postulation', $ownPostulationIds)->delete();
            }
            DB::table('postulations')->where('user_id', $userId)->delete();

            // Profil CV et ses tables filles.
            if ($cvProfileIds !== []) {
                foreach (['cv_formations', 'cv_competences', 'cv_experiences', 'cv_langues', 'cv_perfectionnements', 'cv_benevolats', 'cv_generes'] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->whereIn('cv_profile_id', $cvProfileIds)->delete();
                    }
                }
                DB::table('cv_profiles')->whereIn('id', $cvProfileIds)->delete();
            }

            // Secteurs et compétences du candidat.
            foreach (['candidate_sectors', 'candidate_skills'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('candidate_id', $userId)->delete();
                }
            }

            foreach (['notifications', 'user_abonnements'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('user_id', $userId)->delete();
                }
            }
            if (Schema::hasTable('notification_settings') && Schema::hasColumn('notification_settings', 'user_id')) {
                DB::table('notification_settings')->where('user_id', $userId)->delete();
            }

            // Sessions, jetons Sanctum, rôles/permissions Spatie.
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->where('tokenable_id', $userId)
                    ->delete();
            }
            foreach (['model_has_roles', 'model_has_permissions'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)
                        ->where('model_type', User::class)
                        ->where('model_id', $userId)
                        ->delete();
                }
            }

            // Jetons de vérification / réinitialisation liés au courriel.
            foreach (['email_verifications', 'password_reset_tokens'] as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'email')) {
                    DB::table($table)->where('email', $email)->delete();
                }
            }

            // Suppression définitive (déclenche aussi les cascades FK
            // là où elles existent).
            $user->forceDelete();
        });

        // --- Fichiers, après commit seulement ---
        foreach (array_unique(array_filter($privateFiles)) as $path) {
            PrivateDocuments::delete($path);
        }
        foreach (array_unique(array_filter($publicFiles)) as $path) {
            $this->deletePublicFile($path);
        }
    }

    private function deletePublicFile(string $path): void
    {
        $relative = ltrim(str_replace('\\', '/', trim($path)), '/');
        if (str_starts_with($relative, 'storage/')) {
            $relative = substr($relative, strlen('storage/'));
        }
        if ($relative === '' || str_contains($relative, '..') || basename($relative) === 'default.jpg') {
            return;
        }

        Storage::disk('public')->delete($relative);

        $publicFile = public_path($relative);
        if (is_file($publicFile)) {
            @unlink($publicFile);
        }
    }
}

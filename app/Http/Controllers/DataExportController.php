<?php

namespace App\Http\Controllers;

use App\Models\CvGenere;
use App\Models\UserAbonnement;
use App\Support\PrivateDocuments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Export des données personnelles de l'utilisateur connecté (Loi 25) :
 * archive ZIP contenant un JSON complet de SES données (compte, profil
 * CV, secteurs/compétences, candidatures, entreprise et offres,
 * abonnements, notifications) et ses fichiers privés (CV, lettres,
 * autres documents, CV générés, extrait RCCM) ainsi que sa photo/logo.
 *
 * Confirmation par mot de passe exigée avant téléchargement, route
 * limitée par throttle. Volontairement exclus : données d'autrui
 * (candidatures reçues par une entreprise) et tout secret (mot de
 * passe, jetons, identifiants de connexion sociale).
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validateWithBag('dataExport', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user()->load([
            'cvProfile.formations',
            'cvProfile.competences',
            'cvProfile.experiences',
            'cvProfile.langues',
            'cvProfile.perfectionnements',
            'cvProfile.benevolats',
            'entreprise.offres',
            'postulations.offre',
            'notifications',
        ]);

        // Fichiers à joindre : [chemin absolu, nom dans l'archive].
        $files = [];
        $addPrivate = function (?string $path, string $folder) use (&$files) {
            $resolved = PrivateDocuments::resolve($path);
            if ($resolved !== null) {
                $files[] = [$resolved, $folder.'/'.basename($resolved)];
            }
        };

        $addPrivate($user->cv, 'cv');

        $autresDocs = collect();
        if ($user->postulations->isNotEmpty() && Schema::hasTable('autres_docs')) {
            $autresDocs = DB::table('autres_docs')
                ->whereIn('id_postulation', $user->postulations->pluck('id'))
                ->get();
        }
        foreach ($user->postulations as $postulation) {
            $addPrivate($postulation->cv, 'candidatures');
            $addPrivate($postulation->cover_letter, 'candidatures');
            $addPrivate($postulation->lettre_motivation, 'candidatures');
        }
        foreach ($autresDocs as $doc) {
            $addPrivate($doc->path, 'documents');
        }

        $cvGeneres = CvGenere::whereHas('cvProfile', fn ($q) => $q->where('user_id', $user->id))->get();
        foreach ($cvGeneres as $cvGenere) {
            $addPrivate($cvGenere->chemin_fichier, 'cv-generes');
        }

        if ($user->entreprise && Schema::hasColumn('entreprises', 'extrait_rccm') && ! empty($user->entreprise->extrait_rccm)) {
            $extrait = (string) $user->entreprise->extrait_rccm;
            $addPrivate(str_contains($extrait, '/') ? $extrait : 'assets/documents/rccm/'.$extrait, 'entreprise');
        }

        // Photo / logo (fichiers publics de l'utilisateur).
        $addPublic = function (?string $path, ?string $prefix = null) use (&$files) {
            if (empty($path) || str_starts_with($path, 'http') || $path === 'default.jpg') {
                return;
            }
            $relative = str_contains($path, '/') ? ltrim($path, '/') : ($prefix ? $prefix.$path : $path);
            if (str_contains($relative, '..')) {
                return;
            }
            $candidate = Storage::disk('public')->exists($relative)
                ? Storage::disk('public')->path($relative)
                : public_path($relative);
            if (is_file($candidate)) {
                $files[] = [$candidate, 'profil/'.basename($candidate)];
            }
        };
        $addPublic($user->profile_photo_path, 'assets/images/user_pdp/');
        if ($user->entreprise) {
            $addPublic($user->entreprise->logo);
        }

        // Déduplication (même fichier référencé plusieurs fois).
        $seen = [];
        $files = array_values(array_filter($files, function ($file) use (&$seen) {
            if (isset($seen[$file[0]])) {
                return false;
            }
            $seen[$file[0]] = true;

            return true;
        }));

        $candidateSectors = DB::table('candidate_sectors')
            ->leftJoin('sectors', 'sectors.id', '=', 'candidate_sectors.sector_id')
            ->leftJoin('diplomes', 'diplomes.id', '=', 'candidate_sectors.diplome_id')
            ->where('candidate_sectors.candidate_id', $user->id)
            ->get([
                'sectors.name as secteur',
                'diplomes.nom_diplome as diplome',
                'candidate_sectors.experience_years',
            ])
            ->map(fn ($row) => [
                'secteur' => $row->secteur,
                'diplome' => $row->diplome,
                'annees_experience' => $row->experience_years,
            ])->all();

        $candidateSkills = DB::table('candidate_skills')
            ->leftJoin('skills', 'skills.id', '=', 'candidate_skills.skill_id')
            ->where('candidate_skills.candidate_id', $user->id)
            ->get([
                'skills.name as competence',
                'candidate_skills.level',
                'candidate_skills.years_experience',
                'candidate_skills.is_validated',
            ])
            ->map(fn ($row) => [
                'competence' => $row->competence,
                'niveau' => $row->level,
                'annees_experience' => $row->years_experience,
                'validee' => (bool) $row->is_validated,
            ])->all();

        $data = [
            'exporte_le' => now()->toIso8601String(),
            'compte' => [
                'prenom' => $user->prenom,
                'nom' => $user->name,
                'email' => $user->email,
                'telephone' => $user->telephone,
                'adresse' => $user->adresse,
                'photo_profil' => $user->profile_photo_path,
                'salaire_minimum_souhaite' => $user->salary_expectation_min,
                'roles' => $user->getRoleNames()->all(),
                'courriel_verifie_le' => $user->email_verified_at?->toIso8601String(),
                'age_minimum_atteste_le' => $user->age_attested_at?->toIso8601String(),
                'compte_cree_le' => $user->created_at?->toIso8601String(),
            ],
            'profil_cv' => $user->cvProfile?->makeHidden(['user_id'])->toArray(),
            'secteurs_candidat' => $candidateSectors,
            'competences_candidat' => $candidateSkills,
            'cv_generes' => $cvGeneres->map(fn ($cvGenere) => [
                'id' => $cvGenere->id,
                'offre_id' => $cvGenere->offre_id,
                'nom_fichier' => $cvGenere->nom_fichier,
                'template_style' => $cvGenere->template_style ?? null,
                'date_generation' => $cvGenere->date_generation,
                'cree_le' => $cvGenere->created_at?->toIso8601String(),
            ])->all(),
            'entreprise' => $user->entreprise
                ? $user->entreprise->makeHidden(['user_id'])->toArray()
                : null,
            'offres_publiees' => $user->entreprise
                ? $user->entreprise->offres->map(fn ($offre) => [
                    'id' => $offre->id,
                    'titre' => $offre->titre,
                    'poste' => $offre->poste,
                    'description' => $offre->description,
                    'localisation' => $offre->localisation,
                    'statut' => $offre->status,
                    'creee_le' => $offre->created_at?->toIso8601String(),
                ])->all()
                : [],
            'candidatures' => $user->postulations->map(fn ($postulation) => [
                'id' => $postulation->id,
                'offre' => $postulation->offre?->titre,
                'statut' => $postulation->status,
                'automatique' => (bool) $postulation->autopostulation,
                'score_matching' => $postulation->match_score,
                'cv_joint' => ! empty($postulation->cv),
                'lettre_jointe' => ! empty($postulation->cover_letter) || ! empty($postulation->lettre_motivation),
                'deposee_le' => $postulation->created_at?->toIso8601String(),
            ])->all(),
            'abonnements' => UserAbonnement::with('abonnement')
                ->where('user_id', $user->id)
                ->get()
                ->map(fn ($abonnement) => [
                    'plan' => $abonnement->abonnement?->nom,
                    'montant' => $abonnement->abonnement?->montant,
                    'date_debut' => $abonnement->date_debut?->toDateString(),
                    'date_fin' => $abonnement->date_fin?->toDateString(),
                    'statut' => $abonnement->status,
                    'reference_paiement' => $abonnement->stripe_payment_intent_id ?? $abonnement->stripe_checkout_session_id,
                ])->all(),
            'notifications' => $user->notifications->map(fn ($notification) => [
                'titre' => $notification->title,
                'message' => $notification->message,
                'lue' => (bool) $notification->is_read,
                'recue_le' => $notification->created_at?->toIso8601String(),
            ])->all(),
            'fichiers_joints' => array_map(fn ($file) => $file[1], $files),
        ];

        $zipPath = tempnam(sys_get_temp_dir(), 'export-matchjuste-');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString(
            'mes-donnees-matchjuste.json',
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        $usedNames = [];
        foreach ($files as [$absolute, $name]) {
            // Évite les collisions de noms dans l'archive.
            $unique = $name;
            $i = 2;
            while (isset($usedNames[$unique])) {
                $unique = preg_replace('/(\.[^.]+)?$/', '-'.$i.'$1', $name, 1);
                $i++;
            }
            $usedNames[$unique] = true;
            $zip->addFile($absolute, $unique);
        }
        $zip->close();

        $filename = 'mes-donnees-matchjuste-'.now()->format('Ymd').'.zip';

        return response()->download($zipPath, $filename, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }
}

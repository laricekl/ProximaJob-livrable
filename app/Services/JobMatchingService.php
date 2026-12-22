<?php

namespace App\Services;

use App\Models\Offre;
use App\Models\User;
use App\Models\Notification;  
use App\Models\CandidateSector;
use App\Models\CandidateSkill;
use App\Models\JobOfferSkill;
use App\Models\Postulation;
use App\Models\CvProfile;
use App\Models\CvGenere;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Prism\Prism\Prism;
use Prism\Prism\Enums\Provider;

class JobMatchingService
{
    private const MIN_MATCH_SCORE = 50;
    private const MAX_APPLICATIONS_PER_DAY = 3;
    private const DEFAULT_CV_OPTIONS = [
        'template_style' => 'modern',
        'include_photo' => false,
        'accent_color' => 'blue',
        'font_style' => 'sober',
        'density' => 'balanced',
        'section_order' => 'skills_first',
        'page_limit' => 2,
        'summary_tone' => 'professional',
        'sections' => ['software', 'languages', 'perfectionnements', 'benevolats'],
    ];
    

    private function parseExperienceInterval(?string $expString): ?array
    {
        $normalized = Str::lower(trim((string) $expString));
        $normalized = str_replace(['–', '—'], '-', $normalized);

        if (in_array($normalized, ['', '0', 'non exigée', 'non exigee'], true)) {
            return null;
        }

        if (preg_match('/^(\d+)\s*(?:ans?)?\s*(?:et\s+plus|\+)$/', $normalized, $matches)) {
            return ['min' => (float) $matches[1], 'max' => null];
        }

        if (preg_match('/(\d+)\s*-\s*(\d+)/', $normalized, $matches)) {
            return ['min' => (float)$matches[1], 'max' => (float)$matches[2]];
        }

        if (preg_match('/^(\d+)/', $normalized, $matches)) {
            return ['min' => (float)$matches[1], 'max' => (float)$matches[1]];
        }

        return null;
    }


    private function calculateTechnicalSkillsPercentage(int $offerId, int $candidateId): ?float
    {
        // Compétences techniques requises par l'offre
        $requiredTechnicalSkillIds = JobOfferSkill::where('job_offer_id', $offerId)
            ->where('skill_type', 'technical')
            ->pluck('skill_id')
            ->toArray();
        
        if (empty($requiredTechnicalSkillIds)) {
            return null;
        }
        
        // Compétences techniques du candidat
        $candidateTechnicalSkillIds = CandidateSkill::where('candidate_id', $candidateId)
            ->pluck('skill_id')
            ->toArray();
        
        // Calculer le pourcentage de correspondance
        $matchingSkills = array_intersect($requiredTechnicalSkillIds, $candidateTechnicalSkillIds);
        $matchPercentage = (count($matchingSkills) / count($requiredTechnicalSkillIds)) * 100;
        
        return round($matchPercentage, 2);
    }

    private function calculateGeneralSkillsScore(int $offerId, int $candidateId): ?float
    {
        // Compétences générales requises par l'offre
        $requiredGeneralSkillIds = JobOfferSkill::where('job_offer_id', $offerId)
            ->whereIn('skill_type', ['general', 'methodological', 'digital'])
            ->pluck('skill_id')
            ->toArray();
        
        if (empty($requiredGeneralSkillIds)) {
            return null;
        }
        
        // Compétences générales du candidat
        $candidateGeneralSkillIds = CandidateSkill::where('candidate_id', $candidateId)
            ->pluck('skill_id')
            ->toArray();
        
        // Calculer le pourcentage de correspondance
        $matchingSkills = array_intersect($requiredGeneralSkillIds, $candidateGeneralSkillIds);
        $matchPercentage = (count($matchingSkills) / count($requiredGeneralSkillIds)) * 100;
        
        return round($matchPercentage, 2);
    }

    public function calculateCompatibility(int $offerId, int $candidateId): array
    {
        $criteria = [
            'technical_skills_match' => [
                'score' => $this->calculateTechnicalSkillsPercentage($offerId, $candidateId),
                'weight' => 0.40,
            ],
            'general_skills_match' => [
                'score' => $this->calculateGeneralSkillsScore($offerId, $candidateId),
                'weight' => 0.40,
            ],
            'experience_match' => [
                'score' => $this->calculateExperienceScore($offerId, $candidateId),
                'weight' => 0.20,
            ],
        ];

        $availableCriteria = collect($criteria)
            ->filter(fn (array $criterion) => $criterion['score'] !== null);
        $availableWeight = (float) $availableCriteria->sum('weight');
        $score = $availableWeight > 0
            ? round((float) $availableCriteria->sum(
                fn (array $criterion) => $criterion['score'] * $criterion['weight']
            ) / $availableWeight, 2)
            : null;

        return [
            'score' => $score,
            'details' => [
                'technical_skills_match' => $criteria['technical_skills_match']['score'],
                'general_skills_match' => $criteria['general_skills_match']['score'],
                'experience_match' => $criteria['experience_match']['score'],
                'algorithm_version' => '4.0',
            ],
        ];
    }

    private function calculateMatchScore(int $offerId, int $candidateId): ?float
    {
        return $this->calculateCompatibility($offerId, $candidateId)['score'];
    }

    public function recalculateStoredApplications(?int $offerId = null): int
    {
        $updated = 0;
        $query = Postulation::query()->orderBy('id');

        if ($offerId !== null) {
            $query->where('offre_id', $offerId);
        }

        $query->chunkById(100, function ($applications) use (&$updated) {
            foreach ($applications as $application) {
                if (! Offre::whereKey($application->offre_id)->exists()
                    || ! User::whereKey($application->user_id)->exists()) {
                    continue;
                }

                $compatibility = $this->calculateCompatibility(
                    (int) $application->offre_id,
                    (int) $application->user_id
                );
                $previousDetails = is_array($application->match_details)
                    ? $application->match_details
                    : [];

                $application->forceFill([
                    'match_score' => $compatibility['score'],
                    'algorithm_version' => '4.0',
                    'match_details' => array_merge($compatibility['details'], [
                        'personalized_cv_generated' => (bool) ($previousDetails['personalized_cv_generated'] ?? $application->cv),
                        'cover_letter_generated' => (bool) ($previousDetails['cover_letter_generated'] ?? $application->cover_letter),
                    ]),
                ])->save();

                $updated++;
            }
        });

        return $updated;
    }
    
    /**
     * Ajoute la condition d'expérience selon l'intervalle
     */
    private function addExperienceCondition($query, ?array $experienceInterval): void
    {
        if ($experienceInterval === null) {
            // "Non exigée" → pas de condition d'expérience
            return;
        }
        
        $min = $experienceInterval['min'];
        $max = $experienceInterval['max'];
        
        if ($max === null) {
            // "5 ans et plus" → expérience >= 5
            $query->where('experience_years', '>=', $min);
        } elseif ($min === 0) {
            // "0-6 mois" → expérience entre 0 et 0.5
            $query->whereBetween('experience_years', [0, $max]);
        } elseif ($min === $max) {
            // "1 an" → expérience exactement 1 (ou >= 1 selon préférence)
            $query->where('experience_years', '>=', $min);
        } else {
            // "2-3 ans" → expérience entre 2 et 3
            $query->whereBetween('experience_years', [$min, $max]);
        }
    }
    
    /**
     * Calcule le score d'expérience basé sur l'intervalle
     */
 

    private function calculateExperienceScore(int $offerId, int $candidateId): ?float
    {
        $offer = Offre::findOrFail($offerId);
        $candidate = User::with('candidateSector')->findOrFail($candidateId);
        $experienceInterval = $this->parseExperienceInterval($offer->required_experience);

        if ($experienceInterval === null) {
            return null;
        }

        $minimum = (float) $experienceInterval['min'];
        $candidateExperience = (float) ($candidate->candidateSector?->experience_years ?? 0);

        if ($minimum <= 0 || $candidateExperience >= $minimum) {
            return 100;
        }

        $ratio = $candidateExperience / $minimum;

        return match (true) {
            $ratio >= 0.9 => 80,
            $ratio >= 0.7 => 60,
            $ratio >= 0.5 => 40,
            default => 20,
        };
    }
    
    /**
     * Retourne les offres recommandées pour un candidat, triées par score.
     */
    public function getRecommendedOffers(int $candidateId, int $limit = 6): \Illuminate\Support\Collection
    {
        $offers = Offre::with(['entreprise.user', 'type', 'categorie'])
            ->where('status', 'active')
            ->get();

        $scored = $offers->map(function ($offer) use ($candidateId) {
            $score = $this->calculateMatchScore($offer->id, $candidateId);
            $offer->match_score = $score;
            return $offer;
        })
        ->filter(fn ($o) => $o->match_score > 0)
        ->sortByDesc('match_score')
        ->take($limit);

        return $scored;
    }

    /**
     * Résultats journalisables : compteurs seulement, jamais le détail
     * des candidats (nom, courriel, CV) présent dans candidates_details.
     */
    private function loggableResults(array $results): array
    {
        unset($results['candidates_details']);

        return $results;
    }

    /**
     * Consentement distinct au traitement par IA (envoi du CV à
     * DeepSeek/Gemini). Sans lui, aucun appel fournisseur : les
     * générations retombent sur le traitement local.
     */
    private function hasAiProcessingConsent(int $userId): bool
    {
        return User::whereKey($userId)
            ->whereNotNull('ai_processing_consent_at')
            ->exists();
    }

    /**
     * Lance le processus de matching automatique
     */
    public function processAutoMatching(?int $candidateId = null, bool $dryRun = false): array
    {
        $results = [
            'processed_offers' => 0,
            'candidates_matched' => 0,
            'applications_created' => 0,
            'applications_simulated' => 0,
            'applications_capped' => 0,
            'notifications_sent' => 0,
            'personalized_cvs_generated' => 0,
            'cover_letters_generated'  => 0,
            'errors' => []
        ];

        try {
            $activeOffers = $this->getActiveOffers();
            $results['processed_offers'] = $activeOffers->count();

            $activeOffers->each(function ($offerId) use (&$results, $candidateId, $dryRun) {
                $this->processOfferMatching($offerId, $results, $candidateId, $dryRun);
            });

            Log::info('Auto-matching terminé', $this->loggableResults($results));
            
        } catch (\Exception $e) {
            $results['errors'][] = $e->getMessage();
            Log::error('Erreur dans auto-matching', ['error' => $e->getMessage()]);
        }

        return $results;
    }

    /**
     * Traite le matching pour UNE offre précise (déclenché à sa création).
     * Évite le balayage global historique à chaque nouvelle offre.
     */
    public function processMatchingForOffer(int $offerId, bool $dryRun = false): array
    {
        $results = [
            'processed_offers' => 1,
            'candidates_matched' => 0,
            'applications_created' => 0,
            'applications_simulated' => 0,
            'applications_capped' => 0,
            'notifications_sent' => 0,
            'personalized_cvs_generated' => 0,
            'cover_letters_generated'  => 0,
            'errors' => []
        ];

        try {
            $this->processOfferMatching($offerId, $results, null, $dryRun);

            Log::info('Auto-matching ciblé sur une offre terminé', $this->loggableResults($results));
        } catch (\Exception $e) {
            $results['errors'][] = $e->getMessage();
            Log::error('Erreur dans auto-matching ciblé', ['error' => $e->getMessage()]);
        }

        return $results;
    }

    /**
     * Nombre de candidatures automatiques déjà créées aujourd'hui pour ce candidat.
     */
    private function autoApplicationsTodayCount(int $candidateId): int
    {
        return Postulation::where('user_id', $candidateId)
            ->where('autopostulation', true)
            ->whereDate('application_date', Carbon::today())
            ->count();
    }

    /**
     * Plafond quotidien des candidatures automatiques.
     * MAX_APPLICATIONS_PER_DAY était déclaré mais jamais appliqué avant la Phase 0.
     */
    private function autoApplicationCapReached(int $candidateId): bool
    {
        return $this->autoApplicationsTodayCount($candidateId) >= self::MAX_APPLICATIONS_PER_DAY;
    }

    /**
     * Traite le matching pour une offre spécifique
     */
    private function processOfferMatching(int $offerId, array &$results, ?int $candidateId = null, bool $dryRun = false): void
    {
        $eligibleCandidates = $this->findEligibleCandidates($offerId, $candidateId);

        $results['candidates_details'] = [];

        $eligibleCandidates->each(function ($candidate) use ($offerId, &$results, $dryRun) {
            // Formater les données du candidat
            $candidateData = $this->formatCandidateData($candidate);
            $results['candidates_details'][] = $candidateData;

            // Compatibilité calculée une seule fois : son détail est réutilisé
            // tel quel par createAutoApplication (avant : recalcul complet).
            $compatibility = $this->calculateCompatibility($offerId, $candidate->id);
            $matchScore = $compatibility['score'];

            if ($matchScore === null || $matchScore < self::MIN_MATCH_SCORE) {
                return;
            }

            if ($this->hasAlreadyApplied($candidate->id, $offerId)) {
                return;
            }

            // Plafond quotidien des candidatures automatiques (Phase 0).
            if ($this->autoApplicationCapReached($candidate->id)) {
                $results['applications_capped'] = ($results['applications_capped'] ?? 0) + 1;
                return;
            }

            // Mode simulation (--dry-run) : on compte, on ne crée rien
            // (aucun appel Gemini, aucune écriture en base).
            if ($dryRun) {
                $results['applications_simulated'] = ($results['applications_simulated'] ?? 0) + 1;
                return;
            }

            $this->createAutoApplication($candidate->id, $offerId, $matchScore, $results, $compatibility);
        });

        $results['candidates_matched'] += $eligibleCandidates->count();
    }

    /**
     * Récupère les IDs des offres actives et non expirées
     */
    private function getActiveOffers(): Collection
    {
        return Offre::where('status', 'active')
            ->where('date_fin', '>=', Carbon::today())
            ->pluck('id');
    }

    /**
     * Trouve les IDs des candidats éligibles pour une offre
     */
    private function findEligibleCandidates(int $offerId, ?int $candidateId = null): Collection
    {
        $offer = Offre::with(['diplomes' => function($query) {
            $query->wherePivot('obligatoire', true);
        }])->findOrFail($offerId);

        $experienceInterval = $this->parseExperienceInterval($offer->required_experience ?? '0');

        // Récupérer les compétences techniques requises pour l'offre
        $requiredTechnicalSkillIds = JobOfferSkill::where('job_offer_id', $offerId)
            ->where('skill_type', 'technical')
            ->pluck('skill_id')
            ->toArray();

        $query = User::with([
                'cvProfile.formations',
                'cvProfile.competences',
                'cvProfile.experiences',
                'cvProfile.langues',
                'cvProfile.perfectionnements',
                'cvProfile.benevolats',
                'cvProfile.cvGeneres',
                'candidateSector',
                'candidateSkills'
            ]);

        // Opt-in obligatoire : seuls les candidats ayant consenti au
        // matching automatique sont éligibles (défaut OFF). Vaut aussi
        // pour un run ciblé sur un candidat précis.
        $query->whereNotNull('auto_matching_consent_at');

        // Si un candidat spécifique est fourni, filtrer uniquement pour lui
        if ($candidateId) {
            $query->where('id', $candidateId);
        }

        // Ajouter uniquement la condition d'expérience
        $query->whereHas('candidateSector', function ($query) use ($experienceInterval) {
            $this->addExperienceCondition($query, $experienceInterval);
        });

        // Filtrer par diplômes obligatoires s'il y en a
        if ($offer->diplomes->isNotEmpty()) {
            $requiredDiplomeIds = $offer->diplomes->pluck('id')->toArray();
            
            foreach ($requiredDiplomeIds as $diplomeId) {
                $query->whereHas('cvProfile.formations', function ($q) use ($diplomeId) {
                    $q->where('diplome_id', $diplomeId);
                });
            }
        }

        // Filtrer par compétences techniques si l'offre en a
        if (!empty($requiredTechnicalSkillIds)) {
            $minRequiredSkills = max(1, ceil(count($requiredTechnicalSkillIds) * 0.6)); // Minimum 60% des compétences

            $query->whereIn('id', function ($subQuery) use ($requiredTechnicalSkillIds, $minRequiredSkills) {
                $subQuery->select('candidate_id')
                    ->from('candidate_skills')
                    ->whereIn('skill_id', $requiredTechnicalSkillIds)
                    ->groupBy('candidate_id')
                    ->havingRaw('COUNT(DISTINCT skill_id) >= ?', [$minRequiredSkills]);
            });
        }

        return $query->get();
    }

    /**
     * Formate les données complètes d'un candidat pour l'utilisation
     */
    private function formatCandidateData(User $candidate): array
    {
        $cvProfile = $candidate->cvProfile;

        if (!$cvProfile) {
            return [
                'user_id' => $candidate->id,
                'error' => 'Aucun profil CV trouvé'
            ];
        }

        return [
            'user_id' => $candidate->id,
            'personal_info' => [
                'nom_complet' => $cvProfile->nom_complet,
                'email' => $cvProfile->email,
                'telephone' => $cvProfile->telephone,
                'adresse' => $cvProfile->adresse,
                'ville' => $cvProfile->ville,
                'code_postal' => $cvProfile->code_postal,
                'province' => $cvProfile->province,
            ],
            'formations' => $cvProfile->formations->map(function ($formation) {
                return [
                    'periode' => $formation->periode,
                    'diplome' => $formation->diplome,
                    'etablissement' => $formation->etablissement,
                    'ordre' => $formation->ordre
                ];
            }),
            'experiences' => $cvProfile->experiences->map(function ($experience) {
                return [
                    'periode' => $experience->periode,
                    'poste' => $experience->poste,
                    'entreprise' => $experience->entreprise,
                    'description' => $experience->description,
                    'ordre' => $experience->ordre
                ];
            }),
            'competences' => [
                'specifiques' => $cvProfile->competences->where('type', 'specifique')->values(),
                'generales' => $cvProfile->competences->where('type', 'generale')->values(),
                'logiciels' => $cvProfile->logiciels ? explode(',', $cvProfile->logiciels) : [],
                'langues_competences' => $cvProfile->langues_competences
            ],
            'langues' => $cvProfile->langues->map(function ($langue) {
                return [
                    'nom' => $langue->nom,
                    'niveau' => $langue->niveau,
                    'ordre' => $langue->ordre
                ];
            }),
            'perfectionnements' => $cvProfile->perfectionnements->map(function ($perfectionnement) {
                return [
                    'annee' => $perfectionnement->annee,
                    'formation' => $perfectionnement->formation,
                    'etablissement' => $perfectionnement->etablissement,
                    'ordre' => $perfectionnement->ordre
                ];
            }),
            'benevolats' => $cvProfile->benevolats->map(function ($benevolat) {
                return [
                    'periode' => $benevolat->periode,
                    'role' => $benevolat->role,
                    'organisation' => $benevolat->organisation,
                    'ordre' => $benevolat->ordre
                ];
            }),
            'cv_generes' => $cvProfile->cvGeneres->map(function ($cvGenere) {
                return [
                    'nom_fichier' => $cvGenere->nom_fichier,
                    'chemin_fichier' => $cvGenere->chemin_fichier,
                    'url_fichier' => $cvGenere->url_fichier
                ];
            }),
            'experience_info' => $candidate->candidateSector ? [
                'experience_years' => $candidate->candidateSector->experience_years
            ] : null
        ];
    }

    private function hasAlreadyApplied(int $candidateId, int $offerId): bool
    {
        return Postulation::where('user_id', $candidateId)
            ->where('offre_id', $offerId)
            ->exists();
    }

    /**
     * Crée une postulation automatique avec CV personnalisé
     */
    private function createAutoApplication(int $candidateId, int $offerId, float $matchScore, array &$results, ?array $compatibility = null): void
    {
        $candidate = User::findOrFail($candidateId);
        $offer = Offre::with('entreprise.user')->findOrFail($offerId);

        // Générer le CV personnalisé
        $personalizedCVPath = $this->generatePersonalizedCV($candidateId, $offerId);
        
        if ($personalizedCVPath) {
            $results['personalized_cvs_generated']++;
        }


         // Générer la lettre de motivation
    $coverLetterPath = $this->generateCoverLetter($candidateId, $offerId);
    
    if ($coverLetterPath) {
        $results['cover_letters_generated']++;
    }


        $compatibility = $compatibility ?? $this->calculateCompatibility($offerId, $candidateId);
        $matchDetails = array_merge($compatibility['details'], [
            'personalized_cv_generated' => !empty($personalizedCVPath),
            'cover_letter_generated' => !empty($coverLetterPath),
        ]);
            
        // Créer la postulation
        $postulation = tap(new Postulation)->forceFill([
                'user_id' => $candidateId,
                'offre_id' => $offerId,
                'match_score' => $matchScore,
                'application_date' => now(),
                'status' => 'en_attente', 
                'autopostulation' => true,
                'cv' => $personalizedCVPath ?? $candidate->cv,
                'cover_letter' => $coverLetterPath,  
                'algorithm_version' => '4.0',
                'match_details' => $matchDetails
            ]);
        $postulation->save();

        // Notification pour le CANDIDAT
        Notification::create([
            'user_id' => $candidateId,  
            'role' => 'candidat',
            'title' => __('Nouvelle candidature assistée par IA'),
            'message' => __('Votre profil a été proposé pour l\'offre "') . $offer->titre . __('" chez ') . ($offer->entreprise?->company_name ?? __('l’entreprise')) . __('. Consultez le dossier envoyé.'),
            'link' => "/user/detail-candidature?id={$postulation->id}",
            'is_read' => false,
            'type' => 'matching',
        ]);

        // Notification pour l'ENTREPRISE
        if ($offer->entreprise && $offer->entreprise->user) {
            Notification::create([
                'user_id' => $offer->entreprise->user->id,
                'role' => 'entreprise',  
                'title' => __('Nouvelle candidature '),
                'message' => __('Un candidat a postulé à votre offre "') . $offer->titre . '"',
                'link' => "/entreprise/offres/{$offerId}/candidatures",  
                'is_read' => false,
            ]);
        }

        $results['applications_created']++;
        $results['notifications_sent'] += 2;

        Log::info('Postulation automatique créée avec CV personnalisé', [
            'candidate_id' => $candidateId,
            'offer_id' => $offerId,
            'score' => $matchScore,
            'personalized_cv' => !empty($personalizedCVPath)
        ]);
    }

    /**
     * Génère un CV personnalisé avec Gemini
     */
    private function generatePersonalizedCV(int $candidateId, int $offerId): ?string
    {
        try {
            $cvProfile = CvProfile::with([
                'formations',
                'competences', 
                'experiences',
                'langues',
                'perfectionnements',
                'benevolats',
            ])->where('user_id', $candidateId)->first();

            if (!$cvProfile) {
                Log::warning('Aucun profil CV trouvé', ['candidate_id' => $candidateId]);
                return null;
            }

            $offer = Offre::findOrFail($offerId);
            $options = $this->normalizeCvCustomizationOptions();
            
            $promptData = $this->preparePromptDataForGemini($cvProfile->id, $offer->id);
            $promptData['customization_options'] = $options;
            $options = $this->normalizeCvCustomizationOptions();
            $promptData['customization_options'] = $options;
            $baseData = $this->personalizeCVData($cvProfile, $offer);
            $structuredData = $this->generateStructuredCVWithGemini($promptData, $candidateId);
            $personalizedData = $this->mergeStructuredCVData($baseData, $structuredData);
            $personalizedData['cv_options'] = $options;
            $personalizedData['cv_limits'] = $this->cvPageLimits($options['page_limit']);
            $personalizedData['cv_options'] = $options;
            $personalizedData['cv_limits'] = $this->cvPageLimits($options['page_limit']);
            
            $pdf = PDF::loadView('cv.personalized-template', $personalizedData)
                ->setPaper('a4')
                ->setOption('dpi', 150)
                ->setOption('defaultFont', 'Arial');
            $filename = $this->generatedCvFilename($candidateId, $options['template_style'], (int) $offer->id);
            $filePath = 'personalized-cvs/' . $filename;
            
            Storage::disk('private')->put($filePath, $pdf->output());

            CvGenere::create([
                'cv_profile_id' => $cvProfile->id,
                'offre_id' => $offer->id,
                'nom_fichier' => $this->generatedCvLabel($cvProfile),
                'chemin_fichier' => $filePath,
                'template_style' => $options['template_style'],
                'include_photo' => $options['include_photo'],
                'accent_color' => $options['accent_color'],
                'font_style' => $options['font_style'],
                'density' => $options['density'],
                'section_order' => $options['section_order'],
                'page_limit' => $options['page_limit'],
                'summary_tone' => $options['summary_tone'],
                'visible_sections' => $options['sections'],
            ]);
            
            Log::info('CV Gemini généré avec succès', [
                'candidate_id' => $candidateId,
                'file_path' => $filePath
            ]);
            
            return $filePath;
            
        } catch (\Exception $e) {
            Log::error('Erreur génération CV', [
                'candidate_id' => $candidateId,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Prépare les données pour le prompt Gemini
     */
    private function preparePromptDataForGemini(int $cvProfileId, int $offerId): array
    {
        // Charger le CV Profile avec toutes les relations
        $cvProfile = CvProfile::with([
            'formations' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at');
            },
            'experiences' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at', 'desc');
            },
            'competences' => function($query) {
                $query->orderBy('type')->orderBy('created_at');
            },
            'langues' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at');
            },
            'perfectionnements' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at', 'desc');
            },
            'benevolats' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at', 'desc');
            }
        ])->findOrFail($cvProfileId);

        // CORRECTION : Charger l'offre avec la relation many-to-many 'diplomes'
        $offer = Offre::with([
            'diplomes',
            'skills.skill',
            'entreprise'
        ])->findOrFail($offerId);

        // CORRECTION : Récupérer tous les noms de diplômes
        $diplomesNoms = $offer->diplomes->pluck('nom_diplome')->toArray();

        return [
            'candidate' => [
                'personal_info' => [
                    'nom' => $cvProfile->nom,
                    'prenom' => $cvProfile->prenom,
                    'email' => $cvProfile->email,
                    'telephone' => $cvProfile->telephone,
                ],
                'formations' => $cvProfile->formations->map(function ($formation) {
                    return [
                        'periode' => $formation->periode,
                        'diplome' => $formation->diplome,
                        'etablissement' => $formation->etablissement,
                        'description' => $formation->description,
                        'ordre' => $formation->ordre
                    ];
                })->toArray(),
                'experiences' => $cvProfile->experiences->map(function ($experience) {
                    return [
                        'periode' => $experience->periode,
                        'poste' => $experience->poste,
                        'entreprise' => $experience->entreprise,
                        'description' => $experience->description,
                        'ordre' => $experience->ordre
                    ];
                })->toArray(),
                'competences' => [
                    'specifiques' => $cvProfile->competences->where('type', 'specifique')
                        ->pluck('description')
                        ->toArray(),
                    'generales' => $cvProfile->competences->where('type', 'generale')
                        ->pluck('description')
                        ->toArray(),
                    'logiciels' => $cvProfile->logiciels ? 
                        array_map('trim', explode(',', $cvProfile->logiciels)) : [],
                    'langues_competences' => $cvProfile->langues_competences
                ],
                'langues' => $cvProfile->langues->map(function ($langue) {
                    return [
                        'nom' => $langue->nom,
                        'niveau' => $langue->niveau,
                        'ordre' => $langue->ordre
                    ];
                })->toArray(),
                'perfectionnements' => $cvProfile->perfectionnements->map(function ($perfectionnement) {
                    return [
                        'annee' => $perfectionnement->annee,
                        'formation' => $perfectionnement->formation,
                        'etablissement' => $perfectionnement->etablissement,
                        'description' => $perfectionnement->description,
                        'ordre' => $perfectionnement->ordre
                    ];
                })->toArray(),
                'benevolats' => $cvProfile->benevolats->map(function ($benevolat) {
                    return [
                        'periode' => $benevolat->periode,
                        'role' => $benevolat->role,
                        'organisation' => $benevolat->organisation,
                        'description' => $benevolat->description,
                        'ordre' => $benevolat->ordre
                    ];
                })->toArray(),
                'autres_informations' => [
                    'objectif_professionnel' => $cvProfile->objectif_professionnel,
                    'autres_competences' => $cvProfile->autres_competences,
                    'interets' => $cvProfile->interets,
                ]
            ],
            'offer' => [
                'titre' => $offer->titre,
                'poste' => $offer->poste,
                'description' => $offer->description,
                'competences_requises' => $offer->competences,
                'langues_requises' => $offer->langues,
                'diplomes_requis' => $diplomesNoms, // CORRECTION : Tableau de diplômes
                'annee_experience' => $offer->annee_experience,
                'missions' => $offer->missions,
                'criteres' => $offer->criteres,
                'entreprise' => [
                    'nom' => $offer->entreprise->name ?? null,
                    'description' => $offer->entreprise->description ?? null,
                ],
                'skills_detailed' => $offer->skills->map(function ($jobOfferSkill) {
                    return [
                        'skill_name' => $jobOfferSkill->skill->name ?? null,
                        'weight' => $jobOfferSkill->weight,
                        'level' => $jobOfferSkill->level,
                    ];
                })->toArray(),
                'avantages' => $offer->avantages,
                'type_contrat' => $offer->type_contrat,
                'salaire' => $offer->salaire,
                'lieu_travail' => $offer->lieu_travail,
            ]
        ];
    }

    /**
     * Prépare les données pour Gemini avec des données manuelles
     */
    private function preparePromptDataForManualCustomization(int $cvProfileId, array $offerData): array
    {
        // Charger le CV Profile avec toutes les relations
        $cvProfile = CvProfile::with([
            'formations' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at');
            },
            'experiences' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at', 'desc');
            },
            'competences' => function($query) {
                $query->orderBy('type')->orderBy('created_at');
            },
            'langues' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at');
            },
            'perfectionnements' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at', 'desc');
            },
            'benevolats' => function($query) {
                $query->orderBy('ordre')->orderBy('created_at', 'desc');
            }
        ])->findOrFail($cvProfileId);

        return [
            'candidate' => [
                'personal_info' => [
                    'nom' => $cvProfile->nom,
                    'prenom' => $cvProfile->prenom,
                    'email' => $cvProfile->email,
                    'telephone' => $cvProfile->telephone,
                ],
                'formations' => $cvProfile->formations->map(function ($formation) {
                    return [
                        'periode' => $formation->periode,
                        'diplome' => $formation->diplome,
                        'etablissement' => $formation->etablissement,
                        'description' => $formation->description,
                    ];
                })->toArray(),
                'experiences' => $cvProfile->experiences->map(function ($experience) {
                    return [
                        'periode' => $experience->periode,
                        'poste' => $experience->poste,
                        'entreprise' => $experience->entreprise,
                        'description' => $experience->description,
                    ];
                })->toArray(),
                'competences' => [
                    'specifiques' => $cvProfile->competences->where('type', 'specifique')
                        ->pluck('description')
                        ->toArray(),
                    'generales' => $cvProfile->competences->where('type', 'generale')
                        ->pluck('description')
                        ->toArray(),
                    'logiciels' => $cvProfile->logiciels ? 
                        array_map('trim', explode(',', $cvProfile->logiciels)) : [],
                    'langues_competences' => $cvProfile->langues_competences
                ],
                'langues' => $cvProfile->langues->map(function ($langue) {
                    return [
                        'nom' => $langue->nom,
                        'niveau' => $langue->niveau,
                    ];
                })->toArray(),
                'perfectionnements' => $cvProfile->perfectionnements->map(function ($perfectionnement) {
                    return [
                        'annee' => $perfectionnement->annee,
                        'formation' => $perfectionnement->formation,
                        'etablissement' => $perfectionnement->etablissement,
                    ];
                })->toArray(),
                'benevolats' => $cvProfile->benevolats->map(function ($benevolat) {
                    return [
                        'periode' => $benevolat->periode,
                        'role' => $benevolat->role,
                        'organisation' => $benevolat->organisation,
                    ];
                })->toArray(),
            ],
            'offer' => [
                'titre' => $offerData['offer_title'],
                'poste' => $offerData['offer_title'],
                'description' => $offerData['offer_details'],
                'competences_requises' => $offerData['key_requirements'] ?? '',
                'entreprise' => [
                    'nom' => $offerData['company_name'] ?? 'Entreprise Cible'
                ],
                'template_style' => $offerData['template_style'] ?? 'modern',
                // NOUVEAUX CHAMPS POUR LA GESTION DES DIPLÔMES
                'diplome_requis' => $offerData['required_diploma'] ?? null,
                'masquer_diplomes_superieurs' => $offerData['hide_higher_degrees'] ?? false
            ],
            'customization_instructions' => [
                'hide_higher_degrees' => $offerData['hide_higher_degrees'] ?? false,
                'required_diploma_level' => $offerData['required_diploma'] ?? null,
                'focus_on_relevant_experience' => $offerData['focus_relevant'] ?? true,
                'simplify_language' => $offerData['simplify_language'] ?? false
            ]
        ];
    }
    
private function normalizePromptList(array|string|null $value): array
{
    if (is_array($value)) {
        return array_values(array_filter(array_map(static function ($item) {
            return trim((string) $item);
        }, $value)));
    }

    if (!is_string($value) || trim($value) === '') {
        return [];
    }

    $parts = preg_split('/[\n,;|]+/', $value) ?: [];

    return array_values(array_filter(array_map(static function ($item) {
        return trim($item);
    }, $parts)));
}
    /**
     * Génère un CV personnalisé avec Gemini sans créer de postulation  
     */
    public function generateCVForCandidate(int $candidateId, int $offerId): array
    {
        try {
            $cvProfile = CvProfile::with([
                'formations',
                'competences', 
                'experiences',
                'langues',
                'perfectionnements',
                'benevolats'
            ])->where('user_id', $candidateId)->first();

            if (!$cvProfile) {
                return ['error' => 'Aucun profil CV trouvé'];
            }

            // CORRECTION : Charger 'diplomes' au lieu de 'diplome'
            $offer = Offre::with(['skills.skill', 'diplomes'])->findOrFail($offerId);
            
            // CORRECTION : Passer les IDs au lieu des objets
            $promptData = $this->preparePromptDataForGemini($cvProfile->id, $offer->id);
            $baseData = $this->personalizeCVData($cvProfile, $offer);
            $structuredData = $this->generateStructuredCVWithGemini($promptData, $candidateId);
            $personalizedData = $this->mergeStructuredCVData($baseData, $structuredData);

            return [
                'success' => true,
                'candidate_name' => $cvProfile->prenom . ' ' . $cvProfile->nom,
                'offer_title' => $offer->titre,
                'cv_data' => $personalizedData,
                'prompt_data' => $promptData // Pour debug
            ];
            
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Personnalise les données du CV selon l'offre
     */
    private function personalizeCVData(CvProfile $cvProfile, $offer): array
    {
        $data = [
            'nom' => $cvProfile->nom,
            'prenom' => $cvProfile->prenom,
            'email' => $cvProfile->email,
            'telephone' => $cvProfile->telephone,
            'adresse' => $cvProfile->adresse,
            'ville' => $cvProfile->ville,
            'code_postal' => $cvProfile->code_postal,
            'province' => $cvProfile->province,
            'langues_competences' => $cvProfile->langues_competences,
            'logiciels' => $cvProfile->logiciels,
            'formations' => $cvProfile->formations,
            'competences' => $cvProfile->competences,
            'experiences' => $cvProfile->experiences,
            'langues' => $cvProfile->langues,
            'perfectionnements' => $cvProfile->perfectionnements,
            'benevolats' => $cvProfile->benevolats,
            'offer_title' => $offer->titre,
            'personalization_note' => $this->generatePersonalizationNote($cvProfile, $offer)
        ];

        $data['photo_data'] = $this->cvPhotoData($cvProfile);

        // Réorganiser les compétences selon les besoins de l'offre
        if (isset($offer->skills) && $offer->skills instanceof Collection && $offer->skills->isNotEmpty()) {
            $data['competences'] = $this->prioritizeSkills($data['competences'], $offer);
        }

        // Réorganiser les expériences selon la pertinence
        $data['experiences'] = $this->prioritizeExperiences($data['experiences']);

        return $data;
    }

    private function cvPhotoData(CvProfile $cvProfile): ?string
    {
        $filename = $cvProfile->user?->profile_photo_path;
        if (! $filename || in_array($filename, ['default.jpg', 'default_profile.jpg', 'profildefault.jpeg'], true)) {
            return null;
        }

        $path = public_path('assets/images/user_pdp/'.basename($filename));
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($path));
    }

    /**
     * Priorise les compétences selon les besoins de l'offre
     */
    private function prioritizeSkills(Collection $competences, Offre $offer): Collection
    {
        $requiredSkillIds = $offer->skills->pluck('skill_id')->toArray();
        
        return $competences->sortByDesc(function ($competence) use ($requiredSkillIds) {
            // Ici vous pouvez implémenter une logique de matching des compétences
            // Pour l'instant, on garde l'ordre original
            return 1;
        });
    }

    /**
     * Priorise les expériences selon la pertinence pour l'offre
     */
    private function prioritizeExperiences(Collection $experiences): Collection
    {
        return $experiences->sortByDesc(function ($experience) {
            // Prioriser les expériences les plus récentes
            return $experience->created_at;
        });
    }

    /**
     * Génère une note de personnalisation pour le CV
     */
    private function generatePersonalizationNote(CvProfile $cvProfile, $offer): string
    {
        return " " . $offer->titre;
    }

    private function generateStructuredCVWithGemini(array $promptData, ?int $candidateId = null): ?array
    {
        // Sans consentement IA distinct, aucun envoi au fournisseur.
        if ($candidateId === null || ! $this->hasAiProcessingConsent($candidateId)) {
            return null;
        }

        try {
            $prompt = $this->buildStructuredCVPrompt($promptData);

            Log::info('Envoi prompt Gemini structure CV', [
                'longueur' => strlen($prompt),
                'candidate_id' => $candidateId,
            ]);

            $response = Prism::text()
                ->using(Provider::Gemini, 'gemini-2.5-flash')
                ->withPrompt($prompt)
                ->generate();

            $decoded = $this->decodeStructuredCVResponse(trim($response->text));

            if (! $decoded) {
                Log::warning('Réponse Gemini structure CV invalide');
                return null;
            }

            $options = $this->normalizeCvCustomizationOptions($promptData['customization_options'] ?? []);

            return $this->normalizeStructuredCVData($decoded, $this->cvPageLimits($options['page_limit']));
        } catch (\Exception $e) {
            Log::warning('Erreur Gemini structure CV', ['error' => $e->getMessage()]);
            return null;
        }
    }

    private function buildStructuredCVPrompt(array $promptData): string
    {
        $candidate = $promptData['candidate'];
        $offer = $promptData['offer'];
        $options = $this->normalizeCvCustomizationOptions($promptData['customization_options'] ?? []);
        $limits = $this->cvPageLimits($options['page_limit']);
        $requiredSkills = $this->normalizePromptList($offer['competences_requises'] ?? []);
        $schema = [
            'langues_competences' => '',
            'logiciels' => '',
            'competences' => [['description' => '']],
            'experiences' => [['periode' => '', 'poste' => '', 'entreprise' => '', 'description' => '']],
            'formations' => [['periode' => '', 'diplome' => '', 'etablissement' => '']],
            'perfectionnements' => [['annee' => '', 'formation' => '', 'etablissement' => '']],
            'langues' => [['nom' => '', 'niveau' => '']],
            'benevolats' => [['periode' => '', 'role' => '', 'organisation' => '']],
        ];

        return "Tu adaptes le contenu d'un CV, mais tu ne génères jamais de HTML ni de CSS.\n"
            ."Réponds uniquement avec un JSON valide, sans markdown.\n"
            ."Le PDF final sera généré par un template fixe. Ne mentionne jamais que le CV est généré, personnalisé, adapté, automatique ou simplifié.\n"
            ."Ne retourne aucune adresse, ville, code postal ou localisation personnelle.\n"
            ."Objectif: sélectionner et reformuler sobrement les informations les plus pertinentes pour l'offre.\n"
            ."Ton du résumé/compétences: {$options['summary_tone']}.\n"
            ."Longueur demandée: {$options['page_limit']} page(s). Sections autorisées: ".implode(', ', $options['sections']).".\n"
            ."Limites: {$limits['experiences']} expériences, {$limits['formations']} formations, {$limits['competences']} compétences, {$limits['perfectionnements']} perfectionnements, {$limits['langues']} langues, {$limits['benevolats']} bénévolats. Descriptions d'expérience: 220 caractères maximum.\n"
            ."Schema JSON attendu: ".json_encode($schema, JSON_UNESCAPED_UNICODE)."\n\n"
            ."Candidat: ".json_encode($candidate, JSON_UNESCAPED_UNICODE)."\n\n"
            ."Offre: ".json_encode([
                'poste' => $offer['poste'] ?? '',
                'entreprise' => $offer['entreprise']['nom'] ?? '',
                'description' => $offer['description'] ?? '',
                'competences_requises' => $requiredSkills,
            ], JSON_UNESCAPED_UNICODE);
    }

    private function buildCVPrompt(array $promptData): string
    {
        $candidate = $promptData['candidate'] ?? [];
        $offer = $promptData['offer'] ?? [];
        $requiredSkills = $this->normalizePromptList($offer['competences_requises'] ?? []);

        return "Candidat: ".json_encode($candidate, JSON_UNESCAPED_UNICODE)."\n"
            ."Poste visé: ".($offer['poste'] ?? '')."\n"
            ."Entreprise: ".($offer['entreprise']['nom'] ?? '')."\n"
            ."Compétences requises par l'offre: ".implode(', ', $requiredSkills);
    }

    private function decodeStructuredCVResponse(string $response): ?array
    {
        $response = trim($response);
        $response = preg_replace('/^```json\s*/i', '', $response) ?? $response;
        $response = preg_replace('/^```\s*/', '', $response) ?? $response;
        $response = preg_replace('/```\s*$/', '', $response) ?? $response;

        if (! str_starts_with($response, '{')) {
            $start = strpos($response, '{');
            $end = strrpos($response, '}');

            if ($start !== false && $end !== false && $end > $start) {
                $response = substr($response, $start, $end - $start + 1);
            }
        }

        $decoded = json_decode($response, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function normalizeStructuredCVData(array $data, array $limits): array
    {
        $cleanString = fn ($value, $limit = 500) => mb_substr(trim((string) $value), 0, $limit);
        $cleanList = function (string $key, array $fields, int $limit) use ($data, $cleanString) {
            $items = is_array($data[$key] ?? null) ? $data[$key] : [];

            return collect($items)
                ->filter(fn ($item) => is_array($item))
                ->take($limit)
                ->map(function ($item) use ($fields, $cleanString) {
                    $normalized = [];

                    foreach ($fields as $field => $max) {
                        $normalized[$field] = $cleanString($item[$field] ?? '', $max);
                    }

                    return $normalized;
                })
                ->filter(fn ($item) => trim(implode('', $item)) !== '')
                ->values()
                ->all();
        };

        return [
            'langues_competences' => $cleanString($data['langues_competences'] ?? '', 700),
            'logiciels' => $cleanString($data['logiciels'] ?? '', 350),
            'competences' => $cleanList('competences', ['description' => 180], $limits['competences'] ?? 8),
            'experiences' => $cleanList('experiences', ['periode' => 80, 'poste' => 160, 'entreprise' => 160, 'description' => 220], $limits['experiences'] ?? 5),
            'formations' => $cleanList('formations', ['periode' => 80, 'diplome' => 180, 'etablissement' => 180], $limits['formations'] ?? 4),
            'perfectionnements' => $cleanList('perfectionnements', ['annee' => 60, 'formation' => 180, 'etablissement' => 180], $limits['perfectionnements'] ?? 4),
            'langues' => $cleanList('langues', ['nom' => 80, 'niveau' => 80], $limits['langues'] ?? 5),
            'benevolats' => $cleanList('benevolats', ['periode' => 80, 'role' => 180, 'organisation' => 180], $limits['benevolats'] ?? 3),
        ];
    }

    private function mergeStructuredCVData(array $baseData, ?array $aiData): array
    {
        if (! $aiData) {
            return $baseData;
        }

        foreach (['langues_competences', 'logiciels'] as $field) {
            if (! empty($aiData[$field])) {
                $baseData[$field] = $aiData[$field];
            }
        }

        foreach (['competences', 'experiences', 'formations', 'perfectionnements', 'langues', 'benevolats'] as $field) {
            if (! empty($aiData[$field]) && is_array($aiData[$field])) {
                $baseData[$field] = $aiData[$field];
            }
        }

        return $baseData;
    }

    private function normalizeCvCustomizationOptions(array $options = []): array
    {
        $normalized = array_merge(self::DEFAULT_CV_OPTIONS, $options);
        $allowed = [
            'template_style' => array_keys(config('cv_templates', [])),
            'accent_color' => ['blue', 'green', 'bordeaux', 'anthracite', 'petrol'],
            'font_style' => ['sober', 'modern', 'classic'],
            'density' => ['airy', 'balanced', 'compact'],
            'section_order' => ['skills_first', 'experience_first'],
            'summary_tone' => ['direct', 'professional', 'human', 'technical'],
        ];

        foreach ($allowed as $key => $values) {
            if (! in_array($normalized[$key] ?? null, $values, true)) {
                $normalized[$key] = self::DEFAULT_CV_OPTIONS[$key];
            }
        }

        $normalized['page_limit'] = in_array((int) ($normalized['page_limit'] ?? 2), [1, 2, 3], true)
            ? (int) $normalized['page_limit']
            : 2;

        $sections = is_array($normalized['sections'] ?? null) ? $normalized['sections'] : self::DEFAULT_CV_OPTIONS['sections'];
        $normalized['sections'] = array_values(array_intersect($sections, self::DEFAULT_CV_OPTIONS['sections']));
        $normalized['include_photo'] = (bool) ($normalized['include_photo'] ?? false)
            && (bool) config('cv_templates.'.$normalized['template_style'].'.supports_photo', false);

        return $normalized;
    }

    private function cvPageLimits(int $pageLimit): array
    {
        return match ($pageLimit) {
            1 => ['experiences' => 3, 'formations' => 2, 'competences' => 5, 'perfectionnements' => 2, 'langues' => 4, 'benevolats' => 1],
            3 => ['experiences' => 8, 'formations' => 5, 'competences' => 12, 'perfectionnements' => 5, 'langues' => 6, 'benevolats' => 4],
            default => ['experiences' => 5, 'formations' => 4, 'competences' => 8, 'perfectionnements' => 4, 'langues' => 5, 'benevolats' => 3],
        };
    }

    /**
     * Génère un CV personnalisé pour un utilisateur (hors processus automatique)
     */
    public function generatePersonalizedCVForUser(CvProfile $cvProfile, $virtualOffer, int $userId): array
    {
        try {
            $cvProfile->loadMissing([
                'formations',
                'competences',
                'experiences',
                'langues',
                'perfectionnements',
                'benevolats',
            ]);

            // Utiliser la méthode adaptée pour les données manuelles
            $promptData = $this->preparePromptDataForManualCustomization($cvProfile->id, [
                'offer_title' => $virtualOffer->titre,
                'offer_details' => $virtualOffer->description,
                'key_requirements' => $virtualOffer->competences ?? '',
                'company_name' => $virtualOffer->entreprise->name ?? 'Entreprise Cible',
                'template_style' => $virtualOffer->customization_options['template_style'] ?? 'modern',
                'summary_tone' => $virtualOffer->customization_options['summary_tone'] ?? 'professional',
                'page_limit' => $virtualOffer->customization_options['page_limit'] ?? 2,
                'sections' => $virtualOffer->customization_options['sections'] ?? self::DEFAULT_CV_OPTIONS['sections'],
            ]);
            $options = $this->normalizeCvCustomizationOptions($virtualOffer->customization_options ?? []);
            $promptData['customization_options'] = $options;

            $baseData = $this->personalizeCVData($cvProfile, $virtualOffer);
            $structuredData = $this->generateStructuredCVWithGemini($promptData, $userId);
            $personalizedData = $this->mergeStructuredCVData($baseData, $structuredData);
            $personalizedData['cv_options'] = $options;
            $personalizedData['cv_limits'] = $this->cvPageLimits($options['page_limit']);

            // Le template reste contrôlé par le code. L'IA ne fournit que des données.
            $pdf = PDF::loadView('cv.personalized-template', $personalizedData)
                ->setPaper('a4')
                ->setOption('dpi', 150)
                ->setOption('defaultFont', 'Arial');

            $filename = $this->generatedCvFilename(
                $userId,
                $options['template_style'],
                is_numeric($virtualOffer->id ?? null) ? (int) $virtualOffer->id : null
            );
            $filePath = 'personalized-cvs/' . $filename;
            
            Storage::disk('private')->put($filePath, $pdf->output());

            CvGenere::create([
                'cv_profile_id' => $cvProfile->id,
                'offre_id' => is_numeric($virtualOffer->id ?? null) ? (int) $virtualOffer->id : null,
                'nom_fichier' => $this->generatedCvLabel($cvProfile),
                'chemin_fichier' => $filePath,
                'template_style' => $options['template_style'],
                'include_photo' => $options['include_photo'],
                'accent_color' => $options['accent_color'],
                'font_style' => $options['font_style'],
                'density' => $options['density'],
                'section_order' => $options['section_order'],
                'page_limit' => $options['page_limit'],
                'summary_tone' => $options['summary_tone'],
                'visible_sections' => $options['sections'],
            ]);

            // Log de l'activité
            Log::info('CV personnalisé généré manuellement', [
                'user_id' => $userId,
                'filename' => $filename
            ]);

            return [
                'success' => true,
                'filename' => $filename,
                'file_path' => $filePath,
                'file_url' => route('cv.personalization.inline', ['filename' => basename($filePath)])
            ];

        } catch (\Exception $e) {
            Log::error('Erreur génération CV manuel', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
            
            return [
                'error' => 'Impossible de générer le CV personnalisé. Veuillez réessayer.'
            ];
        }
    }




    /**
 * Génère une lettre de motivation personnalisée avec Gemini
 */
private function generateCoverLetter(int $candidateId, int $offerId): ?string
{
    try {
        $cvProfile = CvProfile::with([
            'formations',
            'experiences',
            'competences'
        ])->where('user_id', $candidateId)->first();

        if (!$cvProfile) {
            Log::warning('Aucun profil CV trouvé pour la lettre de motivation', ['candidate_id' => $candidateId]);
            return null;
        }

        // Charger l'offre avec l'entreprise
        $offer = Offre::with(['entreprise'])->findOrFail($offerId);
        
        // Sans consentement IA distinct, aucun envoi au fournisseur :
        // lettre de base générée localement.
        if (! $this->hasAiProcessingConsent($candidateId)) {
            $coverLetterContent = $this->generateBasicCoverLetter($cvProfile, $offer);
            $pdf = PDF::loadHTML($coverLetterContent)
                ->setPaper('a4')
                ->setOption('dpi', 150);
            $filename = 'lettre_motivation_' . \Illuminate\Support\Str::uuid()->toString() . '.pdf';
            $filePath = 'cover-letters/' . $filename;
            Storage::disk('private')->put($filePath, $pdf->output());
            Log::info('Lettre de motivation générée localement (sans consentement IA)', [
                'candidate_id' => $candidateId,
                'response_length' => strlen($coverLetterContent),
            ]);

            return $filePath;
        }

        // Construire le prompt pour la lettre de motivation avec toutes les informations
        $prompt = $this->buildCoverLetterPrompt($cvProfile, $offer);

        // Appeler Gemini
        $response = Prism::text()
            ->using(Provider::Gemini, 'gemini-2.5-flash')
            ->withPrompt($prompt)
            ->generate();

        // D1 (vérification 14 points) : la sortie du modèle n'est JAMAIS
        // du HTML rendu tel quel. On n'en garde que des paragraphes de
        // texte brut, rendus ensuite dans le template fixe échappé —
        // un lien/script injecté via le CV ou l'offre ne peut pas
        // devenir un élément cliquable du PDF envoyé à l'entreprise.
        $paragraphs = $this->extractCoverLetterParagraphs($response->text);
        $paragraphsLength = array_sum(array_map('mb_strlen', $paragraphs));

        if ($paragraphsLength < 200) {
            Log::warning('Réponse de lettre de motivation trop courte ou invalide, génération fallback', [
                'length' => $paragraphsLength
            ]);
            $coverLetterContent = $this->generateBasicCoverLetter($cvProfile, $offer);
        } else {
            $coverLetterContent = $this->generateBasicCoverLetter($cvProfile, $offer, $paragraphs);
        }
        
        // Convertir en PDF
        $pdf = PDF::loadHTML($coverLetterContent)
            ->setPaper('a4')
            ->setOption('dpi', 150);
        
        $filename = 'lettre_motivation_' . \Illuminate\Support\Str::uuid()->toString() . '.pdf';
        $filePath = 'cover-letters/' . $filename;
        
        Storage::disk('private')->put($filePath, $pdf->output());
        
        Log::info('Lettre de motivation générée avec succès', [
            'candidate_id' => $candidateId,
            'file_path' => $filePath,
            'prompt_length' => strlen($prompt),
            'response_length' => strlen($coverLetterContent)
        ]);
        
        return $filePath;
        
    } catch (\Exception $e) {
        Log::error('Erreur génération lettre de motivation', [
            'candidate_id' => $candidateId,
            'error' => $e->getMessage(),
        ]);
        return null;
    }
}

/**
 * Construit le prompt pour la lettre de motivation
 */
private function buildCoverLetterPrompt(CvProfile $cvProfile, Offre $offer): string
{
    $nomComplet = $cvProfile->prenom . ' ' . $cvProfile->nom;
    $entrepriseNom = $offer->entreprise->company_name ?? 'l\'entreprise';
    $poste = $offer->poste ?? $offer->titre;
    
    // Description de l'entreprise
    $entrepriseDescription = $offer->entreprise->description ?? '';
    
    // Description détaillée de l'offre
    $descriptionOffre = $offer->description ?? '';
    $missionsOffre = $offer->missions ?? '';
    $competencesRequises = $offer->competences ?? '';
    
    // Compétences du candidat
    $competencesCandidat = [];
    if ($cvProfile->competences) {
        foreach ($cvProfile->competences as $competence) {
            $competencesCandidat[] = $competence->description;
        }
    }
    
    // Expériences du candidat
    $experiencesCandidat = [];
    if ($cvProfile->experiences) {
        foreach ($cvProfile->experiences as $experience) {
            $experiencesCandidat[] = [
                'poste' => $experience->poste,
                'entreprise' => $experience->entreprise,
                'periode' => $experience->periode,
                'description' => $experience->description
            ];
        }
    }
    
    // Formations du candidat
    $formationsCandidat = [];
    if ($cvProfile->formations) {
        foreach ($cvProfile->formations as $formation) {
            $formationsCandidat[] = [
                'diplome' => $formation->diplome,
                'etablissement' => $formation->etablissement,
                'periode' => $formation->periode
            ];
        }
    }
    
    // Trouver les correspondances entre compétences requises et compétences du candidat
    $correspondances = [];
    if ($competencesRequises && !empty($competencesCandidat)) {
        $competencesRequisesArray = array_map('trim', explode(',', $competencesRequises));
        foreach ($competencesRequisesArray as $competenceRequise) {
            foreach ($competencesCandidat as $competenceCand) {
                if (stripos($competenceCand, $competenceRequise) !== false || 
                    stripos($competenceRequise, $competenceCand) !== false) {
                    $correspondances[] = $competenceCand;
                }
            }
        }
    }
    
    // Formater les informations du candidat
    $formattedCompetences = implode(', ', array_slice($competencesCandidat, 0, 5));
    $formattedCorrespondances = !empty($correspondances) ? 
        "Compétences correspondant aux exigences: " . implode(', ', array_slice($correspondances, 0, 3)) : 
        "Compétences pertinentes: " . $formattedCompetences;
    
    $formattedExperiences = "";
    foreach (array_slice($experiencesCandidat, 0, 2) as $exp) {
        $formattedExperiences .= "• {$exp['poste']} chez {$exp['entreprise']} ({$exp['periode']}) - {$exp['description']}\n";
    }
    
    $formattedFormations = "";
    foreach (array_slice($formationsCandidat, 0, 2) as $formation) {
        $formattedFormations .= "• {$formation['diplome']} - {$formation['etablissement']} ({$formation['periode']})\n";
    }
    
    // Construire le prompt
    $prompt = "Génère une lettre de motivation professionnelle en français pour $nomComplet.

        INFORMATIONS PERSONNELLES:
        - Nom complet: $nomComplet
        - Email: {$cvProfile->email}
        - Téléphone: {$cvProfile->telephone}
        - Adresse: {$cvProfile->adresse}, {$cvProfile->ville} {$cvProfile->code_postal}

        INFORMATIONS SUR LE POSTE VISÉ:
        - Titre du poste: $poste
        - Entreprise: $entrepriseNom
        - Description du poste: $descriptionOffre
        - Missions principales: $missionsOffre
        - Compétences requises: $competencesRequises

        INFORMATIONS SUR L'ENTREPRISE:
        $entrepriseDescription

        PROFIL DU CANDIDAT:
        $formattedCorrespondances

        EXPÉRIENCES PROFESSIONNELLES PERTINENTES:
        $formattedExperiences

        FORMATIONS PERTINENTES:
        $formattedFormations
        
        INSTRUCTIONS SPÉCIFIQUES POUR LA LETTRE:
        1. Format: Lettre formelle professionnelle en français
        2. Structure (corps de la lettre seulement, sans en-tête, sans date,
        sans objet et sans signature : ils sont ajoutés par le système) :
        - Salutation formelle
        - Paragraphe d'introduction exprimant l'intérêt pour le poste et l'entreprise
        - Paragraphe sur les compétences et expériences pertinentes
        - Paragraphe sur l'adéquation avec l'entreprise et sa mission
        - Paragraphe de conclusion avec appel à l'entretien
        - Formule de politesse standard
        3. Style: Ton professionnel, convaincant et enthousiaste
        4. Personnalisation: Mentionner spécifiquement le poste ($poste) et l'entreprise ($entrepriseNom)
        5. Intégration: Faire référence à des éléments spécifiques de la description de l'entreprise et du poste
        6. Longueur: Maximum 1 page A4 (environ 400-500 mots)
        7. Originalité: Éviter les phrases génériques, personnaliser en fonction des informations fournies

        IMPORTANT: Utiliser les informations sur l'entreprise ($entrepriseNom) et sa description ($entrepriseDescription) pour montrer une réelle compréhension et intérêt pour l'entreprise.

        Génère uniquement le texte brut des paragraphes de la lettre, séparés par une ligne vide, sans aucun HTML, sans markdown, sans lien et sans commentaire.";

            return $prompt;
}

/**
 * D1 (vérification 14 points) : réduit la sortie du modèle à des
 * paragraphes de texte brut bornés. Script/style/head retirés avec
 * leur contenu, balises restantes supprimées (les href disparaissent
 * donc avec les <a>), entités décodées puis ré-échappées au rendu.
 */
private function extractCoverLetterParagraphs(string $text): array
{
    $text = preg_replace('/```[a-z]*\s*/i', '', $text) ?? '';
    $text = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $text) ?? '';
    $text = preg_replace('#</(p|div|li|h[1-6]|tr)>#i', "\n\n", $text) ?? '';
    $text = preg_replace('#<br\s*/?>#i', "\n", $text) ?? '';
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace(["\r\n", "\r"], "\n", $text);

    $paragraphs = [];
    $total = 0;
    foreach (preg_split('/\n\s*\n/', $text) ?: [] as $chunk) {
        $chunk = trim(preg_replace('/[ \t]+/', ' ', $chunk) ?? '');
        if ($chunk === '') {
            continue;
        }
        $chunk = mb_substr($chunk, 0, 1500);
        $paragraphs[] = $chunk;
        $total += mb_strlen($chunk);
        if (count($paragraphs) >= 8 || $total >= 6000) {
            break;
        }
    }

    return $paragraphs;
}

/**
 * Génère une lettre de motivation basique (fallback)
 */
 private function generateBasicCoverLetter(CvProfile $cvProfile, Offre $offer, ?array $paragraphs = null): string
{
    $date = Carbon::now()->format('d/m/Y');
    // D2 (vérification 14 points) : chaque champ interpolé est échappé —
    // un nom d'entreprise/candidat contenant du HTML ne devient jamais
    // un lien cliquable dans le PDF lu par l'autre partie. Même
    // template fixe pour la lettre IA (D1) : seuls les paragraphes de
    // texte brut du modèle y entrent, échappés eux aussi.
    // Balises retirées puis échappement : un nom ne contient pas de
    // HTML, on affiche « Banque », pas le markup littéral.
    $plain = static fn ($value): string => e(trim(strip_tags((string) ($value ?? ''))));
    $nomComplet = $plain(trim(($cvProfile->prenom ?? '') . ' ' . ($cvProfile->nom ?? '')));
    $entrepriseNom = $plain($offer->entreprise->company_name ?? 'Madame, Monsieur');
    $poste = $plain($offer->poste ?? $offer->titre);
    $adresse = $plain($cvProfile->adresse ?? '');
    $villeCodePostal = $plain(trim(($cvProfile->ville ?? '') . ' ' . ($cvProfile->code_postal ?? '')));
    $telephone = $plain($cvProfile->telephone ?? '');
    $email = $plain($cvProfile->email ?? '');

    if ($paragraphs !== null && $paragraphs !== []) {
        $bodyHtml = '';
        foreach ($paragraphs as $paragraph) {
            $bodyHtml .= '<div class="paragraph">' . nl2br(e($paragraph)) . '</div>' . "\n";
        }
    } else {
        $description = $plain($offer->description ?? 'Mon profil correspond aux compétences recherchées pour ce poste.');
        $bodyHtml = <<<BODY
                    <div class="paragraph">
                        Madame, Monsieur,
                    </div>

                    <div class="paragraph">
                        Je me permets de vous adresser ma candidature pour le poste de {$poste} que vous proposez au sein de votre entreprise {$entrepriseNom}.
                    </div>

                      <div class="paragraph">
                        {$description}
                      </div>

                    <div class="paragraph">
                        Fort de mes expériences professionnelles et de mes formations, je suis convaincu de pouvoir apporter une réelle valeur ajoutée à votre équipe.
                    </div>

                    <div class="paragraph">
                        Je serais ravi de pouvoir vous exposer plus en détail mes motivations et compétences lors d'un entretien.
                    </div>

                    <div class="paragraph">
                        Dans l'attente de votre réponse, je vous prie d'agréer, Madame, Monsieur, l'expression de mes salutations distinguées.
                    </div>
        BODY;
    }
    
    // HTML minimaliste pour la lettre de motivation
    $html = <<<HTML
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="utf-8">
                <title>Lettre de Motivation - {$nomComplet}</title>
                <style>
                    body {
                        font-family: 'Helvetica Neue', Arial, sans-serif;
                        line-height: 1.6;
                        color: #333;
                        margin: 0;
                        padding: 20px;
                        max-width: 800px;
                        margin: 0 auto;
                    }
                    .header {
                        display: flex;
                        justify-content: space-between;
                        margin-bottom: 40px;
                        border-bottom: 2px solid #4a90e2;
                        padding-bottom: 20px;
                    }
                    .sender-info {
                        width: 60%;
                    }
                    .date {
                        width: 35%;
                        text-align: right;
                        color: #666;
                    }
                    .recipient {
                        margin: 40px 0;
                    }
                    .subject {
                        font-weight: bold;
                        margin: 30px 0;
                        color: #4a90e2;
                        font-size: 18px;
                    }
                    .content {
                        margin: 20px 0;
                        text-align: justify;
                    }
                    .paragraph {
                        margin-bottom: 20px;
                    }
                    .signature {
                        margin-top: 60px;
                    }
                    .contact-info {
                        font-size: 12px;
                        color: #666;
                        margin-top: 5px;
                    }
                    .company-name {
                        font-weight: bold;
                        color: #2c3e50;
                    }
                    .job-title {
                        color: #e74c3c;
                    }
                </style>
            </head>
            <body>
                <div class="header">
                    <div class="sender-info">
                        <strong>{$nomComplet}</strong><br>
                        <div class="contact-info">
                            {$adresse}<br>
                            {$villeCodePostal}<br>
                            Téléphone: {$telephone}<br>
                            Email: {$email}
                        </div>
                    </div>
                    <div class="date">
                        {$date}
                    </div>
                </div>
                
                <div class="recipient">
                    <strong><span class="company-name">{$entrepriseNom}</span></strong><br>
                    Service des Ressources Humaines
                </div>
                
                <div class="subject">
                    Objet : Candidature au poste de <span class="job-title">{$poste}</span>
                </div>
                
                <div class="content">
                    {$bodyHtml}
                </div>
                
                <div class="signature">
                    <strong>{$nomComplet}</strong>
                </div>
            </body>
            </html>
            HTML;

                return $html;
}

    private function generatedCvLabel(CvProfile $cvProfile): string
    {
        $fullName = trim(($cvProfile->prenom ?? '').' '.($cvProfile->nom ?? ''));
        $label = trim('CV'.($fullName !== '' ? ' - '.$fullName : ''));

        return mb_substr($label, 0, 500);
    }

    private function generatedCvFilename(int $userId, string $templateStyle, ?int $offerId = null): string
    {
        $segments = [
            'cv',
            $userId,
            Str::slug($templateStyle) ?: 'modern',
        ];

        if ($offerId) {
            $segments[] = $offerId;
        }

        $segments[] = now()->format('Ymd_His');
        $segments[] = Str::lower(Str::random(6));

        return implode('_', $segments).'.pdf';
    }
}

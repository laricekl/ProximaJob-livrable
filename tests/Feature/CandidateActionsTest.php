<?php

namespace Tests\Feature;

use App\Jobs\AutoMatchingJob;
use App\Models\AutresDoc;
use App\Models\CandidateSector;
use App\Models\CvExperience;
use App\Models\CvGenere;
use App\Models\CvProfile;
use App\Models\Notification;
use App\Models\Postulation;
use App\Models\UserAbonnement;
use App\Services\JobMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;

class CandidateActionsTest extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    public function test_candidate_can_submit_manual_application_with_required_files(): void
    {
        $candidate = $this->createCandidate();
        $enterprise = $this->createEnterprise();
        $offer = $this->createOfferFor($enterprise);

        $response = $this->actingAs($candidate)->postJson(route('candidatures.store'), [
            'offre_id' => $offer->id,
            'cv' => UploadedFile::fake()->create('cv.pdf', 64, 'application/pdf'),
            'motivation' => UploadedFile::fake()->create('motivation.pdf', 64, 'application/pdf'),
            'additional_docs' => [
                [
                    'intitule' => 'Portfolio',
                    'description' => 'Exemples de realisations',
                    'file' => UploadedFile::fake()->create('portfolio.pdf', 64, 'application/pdf'),
                ],
            ],
        ]);

        $response
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('postulations', [
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'autopostulation' => false,
            'status' => 'en_attente',
        ]);

        $postulation = Postulation::where('user_id', $candidate->id)->where('offre_id', $offer->id)->firstOrFail();
        $this->assertNotNull($postulation->cv);
        $this->assertNotNull($postulation->lettre_motivation);

        $this->assertDatabaseHas('autres_docs', [
            'id_postulation' => $postulation->id,
            'intitule' => 'Portfolio',
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $enterprise->id,
            'role' => 'entreprise',
            'title' => 'Nouvelle candidature reçue',
            'is_read' => false,
        ]);
    }

    public function test_candidate_application_requires_cv_file(): void
    {
        $candidate = $this->createCandidate();
        $offer = $this->createOfferFor();

        $this->actingAs($candidate)
            ->postJson(route('candidatures.store'), ['offre_id' => $offer->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cv'])
            ->assertJsonMissingValidationErrors(['motivation'])
            ->assertJsonPath('errors.cv.0', 'Veuillez joindre votre CV.');
    }

    public function test_candidate_can_submit_application_without_motivation_letter(): void
    {
        $candidate = $this->createCandidate();
        $offer = $this->createOfferFor();

        $this->actingAs($candidate)->postJson(route('candidatures.store'), [
            'offre_id' => $offer->id,
            'cv' => UploadedFile::fake()->create('cv.pdf', 64, 'application/pdf'),
        ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('postulations', [
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'lettre_motivation' => null,
            'status' => 'en_attente',
        ]);
    }

    public function test_candidate_can_apply_with_generated_cv_for_offer(): void
    {
        Storage::fake('public');

        $candidate = $this->createCandidate();
        $enterprise = $this->createEnterprise();
        $offer = $this->createOfferFor($enterprise);
        $cvProfile = CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => $candidate->name,
            'prenom' => $candidate->prenom,
            'email' => $candidate->email,
        ]);
        $generatedPath = 'personalized-cvs/cv_perso_test.pdf';

        Storage::disk('public')->put($generatedPath, 'pdf-content');

        $generatedCv = CvGenere::create([
            'cv_profile_id' => $cvProfile->id,
            'offre_id' => $offer->id,
            'nom_fichier' => 'CV adapte - QA',
            'chemin_fichier' => $generatedPath,
        ]);

        $this->actingAs($candidate)->postJson(route('candidatures.store'), [
            'offre_id' => $offer->id,
            'generated_cv_id' => $generatedCv->id,
            'motivation' => UploadedFile::fake()->create('motivation.pdf', 64, 'application/pdf'),
        ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('postulations', [
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'cv' => $generatedPath,
            'autopostulation' => true,
            'status' => 'en_attente',
        ]);
    }

    public function test_candidate_can_open_ai_application_from_ai_history(): void
    {
        $candidate = $this->createCandidate();
        $offer = $this->createOfferFor();

        $postulation = Postulation::unguarded(fn () => Postulation::create([
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'cv' => 'personalized-cvs/cv_test.pdf',
            'autopostulation' => true,
            'status' => 'en_attente',
        ]));
        $notification = Notification::create([
            'user_id' => $candidate->id,
            'role' => 'candidat',
            'title' => 'Nouvelle candidature assistée par IA',
            'message' => 'Votre profil a été proposé pour cette offre.',
            'link' => route('user.detail-candidature', ['id' => $postulation->id], false),
            'type' => 'matching',
            'is_read' => false,
        ]);

        $this->actingAs($candidate)
            ->get(route('user.historiques_ia'))
            ->assertOk()
            ->assertSee('Nouveau')
            ->assertSee('aria-label="Voir les détails"', false)
            ->assertSee(route('user.detail-candidature', ['id' => $postulation->id]), false);

        $this->actingAs($candidate)
            ->get(route('user.detail-candidature', ['id' => $postulation->id]))
            ->assertOk()
            ->assertSee('Candidature assistée par IA')
            ->assertSee(route('user.historiques_ia'), false);

        $this->assertTrue($notification->fresh()->is_read);
    }

    public function test_candidate_can_preview_ai_application_documents(): void
    {
        Storage::fake('public');

        $candidate = $this->createCandidate();
        $offer = $this->createOfferFor();
        $cvPath = 'personalized-cvs/cv_test.pdf';
        $letterPath = 'cover-letters/letter_test.pdf';

        Storage::disk('public')->put($cvPath, 'cv-content');
        Storage::disk('public')->put($letterPath, 'letter-content');

        $postulation = Postulation::unguarded(fn () => Postulation::create([
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'cv' => $cvPath,
            'cover_letter' => $letterPath,
            'autopostulation' => true,
            'status' => 'en_attente',
        ]));

        $this->actingAs($candidate)
            ->get(route('preview.cv-ia', $postulation))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($candidate)
            ->get(route('preview.letter-ia', $postulation))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_candidate_cannot_apply_to_inactive_offer(): void
    {
        $candidate = $this->createCandidate();
        $offer = $this->createOfferFor(null, ['status' => 'closed']);

        $this->actingAs($candidate)
            ->postJson(route('candidatures.store'), [
                'offre_id' => $offer->id,
                'cv' => UploadedFile::fake()->create('cv.pdf', 64, 'application/pdf'),
                'motivation' => UploadedFile::fake()->create('motivation.pdf', 64, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['offre_id'])
            ->assertJsonPath('errors.offre_id.0', 'Cette offre n\'est plus disponible. Merci de choisir une autre offre.');

        $this->assertDatabaseMissing('postulations', [
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
        ]);
    }

    public function test_candidate_can_update_profile_sector_skills_and_subscription(): void
    {
        Queue::fake();

        $candidate = $this->createCandidate([], false);
        $refs = $this->createHiringReferences();

        $this->actingAs($candidate)
            ->postJson(route('user.profile.update'), [
                'name' => 'Martin',
                'prenom' => 'Camille',
                'email' => $candidate->email,
                'telephone' => '5140000000',
                'adresse' => '123 rue Test',
                'sector_id' => $refs['sector']->id,
                'diplome_id' => $refs['diplome']->id,
                'experience_years' => 4,
                'salary_expectation_min' => 85000,
                'skills' => [$refs['technicalSkill']->id],
                'skill_levels' => [$refs['technicalSkill']->id => 'avancé'],
                'skill_years' => [$refs['technicalSkill']->id => 4],
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'auto_matching_triggered' => true,
            ]);

        $candidate->refresh();

        $this->assertSame('5140000000', $candidate->telephone);
        $this->assertSame(85000, (int) $candidate->salary_expectation_min);
        $this->assertDatabaseHas('candidate_sectors', [
            'candidate_id' => $candidate->id,
            'sector_id' => $refs['sector']->id,
            'diplome_id' => $refs['diplome']->id,
            'experience_years' => 4,
        ]);
        $this->assertDatabaseHas('candidate_skills', [
            'candidate_id' => $candidate->id,
            'skill_id' => $refs['technicalSkill']->id,
            'level' => 'avance',
        ]);
        Queue::assertPushed(AutoMatchingJob::class);

        DB::table('abonnements')->insert([
            'id' => 2,
            'nom' => 'Test candidat',
            'duree' => 'mensuel',
            'montant' => 0,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($candidate)
            ->postJson(route('abonnements.souscrire'), ['abonnement_id' => 2])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('user_abonnements', [
            'user_id' => $candidate->id,
            'abonnement_id' => 2,
            'status' => 'Actif',
        ]);
        $this->assertTrue(UserAbonnement::where('user_id', $candidate->id)->exists());
    }

    public function test_candidate_can_manage_notifications(): void
    {
        $candidate = $this->createCandidate();
        $notification = Notification::create([
            'user_id' => $candidate->id,
            'role' => 'candidat',
            'title' => 'Test notification',
            'message' => 'Message notification',
            'link' => '/user',
            'is_read' => false,
        ]);

        $this->actingAs($candidate)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Test notification');

        $this->actingAs($candidate)
            ->get('/notifications/unread-count')
            ->assertOk()
            ->assertJson(['success' => true, 'count' => 1]);

        $this->actingAs($candidate)
            ->post("/notifications/{$notification->id}/mark-as-read")
            ->assertOk()
            ->assertJson(['success' => true, 'unread_count' => 0]);

        $this->assertTrue($notification->fresh()->is_read);
    }

    public function test_candidate_cannot_manage_enterprise_offer_mutations(): void
    {
        $candidate = $this->createCandidate();
        $offer = $this->createOfferFor();

        $this->actingAs($candidate)
            ->deleteJson(route('offres.destroy', $offer->id))
            ->assertRedirect('/user');

        $this->assertDatabaseHas('offres', ['id' => $offer->id]);
    }

    public function test_legacy_cv_routes_redirect_to_the_current_candidate_cv_flow(): void
    {
        $candidate = $this->createCandidate();

        $this->actingAs($candidate)
            ->get(route('cv.create'))
            ->assertRedirect(route('infos.cv'));

        $this->actingAs($candidate)
            ->get(route('cv.show', ['id' => 123]))
            ->assertRedirect(route('infos.cv'));

        $this->actingAs($candidate)
            ->get(route('cv.edit', ['id' => 123]))
            ->assertRedirect(route('infos.cv'));

        $this->actingAs($candidate)
            ->get(route('cv.form'))
            ->assertRedirect(route('cv.personalization.form'));

        $this->actingAs($candidate)
            ->post(route('cv.generate'))
            ->assertRedirect(route('cv.personalization.form'));
    }

    public function test_candidate_public_profile_uses_real_candidate_data(): void
    {
        $candidate = $this->createCandidate([
            'telephone' => '5141234567',
            'salary_expectation_min' => 78000,
        ]);
        $refs = $this->createHiringReferences();

        CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
            'telephone' => '5141234567',
            'ville' => 'Montreal',
        ]);

        CvExperience::create([
            'cv_profile_id' => $candidate->cvProfile->id,
            'periode' => '2022 - Aujourd hui',
            'poste' => 'Developpeuse Laravel',
            'entreprise' => 'Studio Horizon',
            'description' => 'Pilotage de projets web et livraison continue.',
            'ordre' => 0,
        ]);

        CandidateSector::create([
            'candidate_id' => $candidate->id,
            'sector_id' => $refs['sector']->id,
            'diplome_id' => $refs['diplome']->id,
            'experience_years' => 5,
        ]);

        $candidate->skills()->attach($refs['technicalSkill']->id, [
            'level' => 'avance',
            'years_experience' => 5,
            'is_validated' => true,
        ]);

        $response = $this->actingAs($candidate)
            ->get(route('user.profil-public'))
            ->assertOk()
            ->assertSee('Camille Martin')
            ->assertSee('Developpeuse Laravel')
            ->assertSee('Montreal')
            ->assertSee('78000')
            ->assertSee('Laravel')
            ->assertSee('CV principal')
            ->assertSee(route('cv.principal.inline'), false);

        $content = $response->getContent();
        $this->assertLessThan(
            strpos($content, 'Lettre de présentation'),
            strpos($content, 'Expérience professionnelle')
        );
    }

    public function test_candidate_application_detail_page_uses_real_application_data(): void
    {
        $candidate = $this->createCandidate();
        $enterprise = $this->createEnterprise([], ['company_name' => 'Studio Horizon']);
        $offer = $this->createOfferFor($enterprise, [
            'titre' => 'Analyste Produit',
            'poste' => 'Analyste Produit',
            'localisation' => 'Quebec',
        ]);

        Postulation::unguarded(fn () => Postulation::create([
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'status' => 'en_attente',
            'autopostulation' => false,
        ]));

        $this->actingAs($candidate)
            ->get(route('user.detail-candidature'))
            ->assertOk()
            ->assertSee('Analyste Produit')
            ->assertSee('Studio Horizon')
            ->assertSee('Quebec')
            ->assertSee('Candidature envoyée par le candidat');
    }

    public function test_terminal_application_disables_new_cv_action_and_shows_offer_once(): void
    {
        $candidate = $this->createCandidate();

        foreach (['accepted', 'rejected'] as $index => $status) {
            $offer = $this->createOfferFor(null, [
                'titre' => "Offre clôturée {$index}",
                'poste' => "Offre clôturée {$index}",
                'slug' => "offre-cloturee-{$index}",
            ]);
            $postulation = Postulation::unguarded(fn () => Postulation::create([
                'user_id' => $candidate->id,
                'offre_id' => $offer->id,
                'status' => $status,
                'autopostulation' => false,
            ]));

            $response = $this->actingAs($candidate)
                ->get(route('user.detail-candidature', ['id' => $postulation->id]))
                ->assertOk()
                ->assertSee('Candidature clôturée')
                ->assertDontSee('Préparer un autre CV');

            // {{ }} échappe l'apostrophe en &#039; dans le HTML rendu.
            $this->assertSame(1, substr_count($response->getContent(), 'Voir l&#039;offre'));
        }
    }

    public function test_candidate_can_generate_preview_and_download_a_personalized_cv_without_gemini(): void
    {
        Storage::fake('private');

        $candidate = $this->createCandidate([
            'email' => 'cv-fallback@example.com',
        ]);

        CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
            'telephone' => '5141234567',
            'ville' => 'Montreal',
            'logiciels' => 'Laravel, PHP, SQL',
        ]);

        CvExperience::create([
            'cv_profile_id' => $candidate->cvProfile->id,
            'periode' => '2022 - Aujourd hui',
            'poste' => 'Developpeuse full stack',
            'entreprise' => 'Studio Horizon',
            'description' => 'Conception et livraison de produits web.',
            'ordre' => 0,
        ]);

        $response = $this->actingAs($candidate)->post(route('cv.personalization.generate'), [
            'offer_title' => 'Developpeuse Laravel',
            'offer_details' => 'Nous recherchons une developpeuse Laravel capable de livrer des interfaces fiables et des integrations propres.',
            'company_name' => 'Entreprise QA',
            'key_requirements' => 'Laravel, tests automatises, architecture propre',
            'template_style' => 'modern',
            'accent_color' => 'green',
            'font_style' => 'classic',
            'density' => 'compact',
            'section_order' => 'experience_first',
            'page_limit' => 1,
            'summary_tone' => 'direct',
            'sections_present' => 1,
            'sections' => ['software', 'languages'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', 'CV personnalisé généré avec succès !');

        $files = Storage::disk('private')->files('personalized-cvs');

        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.pdf', $files[0]);

        $this->assertDatabaseHas('cv_generes', [
            'cv_profile_id' => $candidate->cvProfile->id,
            'nom_fichier' => 'CV - Camille Martin',
            'chemin_fichier' => $files[0],
            'template_style' => 'modern',
            'accent_color' => 'green',
            'font_style' => 'classic',
            'density' => 'compact',
            'section_order' => 'experience_first',
            'page_limit' => 1,
            'summary_tone' => 'direct',
        ]);

        $filename = basename($files[0]);

        $this->actingAs($candidate)
            ->get(route('cv.personalization.preview', ['filename' => $filename]))
            ->assertOk()
            ->assertSee($filename)
            ->assertDontSee('Jean Dupont')
            ->assertDontSee('TechCorp');

        $this->actingAs($candidate)
            ->get(route('cv.personalization.inline', ['filename' => $filename]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($candidate)
            ->get(route('cv.personalization.download', ['filename' => $filename]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_candidate_can_generate_distinct_files_with_each_cv_template(): void
    {
        Storage::fake('private');

        $candidate = $this->createCandidate(['email' => 'cv-formats@example.com']);
        $cvProfile = CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
            'telephone' => '5141234567',
            'ville' => 'Montreal',
            'langues_competences' => 'Gestion de projets numériques et amélioration continue.',
            'logiciels' => 'Laravel, PHP, SQL',
        ]);

        CvExperience::create([
            'cv_profile_id' => $cvProfile->id,
            'periode' => '2022 - Aujourd hui',
            'poste' => 'Responsable produit',
            'entreprise' => 'Studio Horizon',
            'description' => 'Pilotage de produits et coordination des équipes.',
            'ordre' => 0,
        ]);

        $service = app(JobMatchingService::class);
        $paths = [];

        $templates = array_keys(config('cv_templates'));

        foreach ($templates as $template) {
            $offer = new \stdClass();
            $offer->id = 'virtual_'.$template;
            $offer->titre = 'Direction de produit';
            $offer->poste = 'Direction de produit';
            $offer->description = 'Piloter la stratégie produit, coordonner les équipes et améliorer les résultats.';
            $offer->competences = 'Leadership, stratégie, livraison';
            $offer->entreprise = (object) ['name' => 'Entreprise QA'];
            $offer->customization_options = [
                'template_style' => $template,
                'include_photo' => in_array($template, ['signature', 'portfolio'], true),
                'accent_color' => 'blue',
                'font_style' => 'sober',
                'density' => 'balanced',
                'section_order' => $template === 'classic' ? 'experience_first' : 'skills_first',
                'page_limit' => 2,
                'summary_tone' => 'professional',
                'sections' => ['software', 'languages', 'perfectionnements', 'benevolats'],
            ];

            $result = $service->generatePersonalizedCVForUser($cvProfile, $offer, $candidate->id);

            $this->assertTrue($result['success'] ?? false);
            $paths[] = $result['file_path'];

            $this->assertDatabaseHas('cv_generes', [
                'cv_profile_id' => $cvProfile->id,
                'chemin_fichier' => $result['file_path'],
                'template_style' => $template,
                'include_photo' => in_array($template, ['signature', 'portfolio'], true),
            ]);
        }

        $this->assertCount(count($templates), array_unique($paths));
        $this->assertCount(count($templates), Storage::disk('private')->files('personalized-cvs'));
    }

    public function test_candidate_cv_personalization_form_can_prefill_from_offer(): void
    {
        $candidate = $this->createCandidate();
        $enterprise = $this->createEnterprise([], [
            'company_name' => 'Atelier Produit Nord',
        ]);
        $offer = $this->createOfferFor($enterprise, [
            'titre' => 'Analyste QA Produit',
            'poste' => 'Analyste QA Produit',
            'description' => 'Valider les parcours utilisateurs et documenter les anomalies prioritaires.',
            'criteres' => 'Tests fonctionnels, communication, Jira',
        ]);

        CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
            'telephone' => '5141234567',
        ]);

        $this->actingAs($candidate)
            ->get(route('cv.personalization.form', ['offre_id' => $offer->id]))
            ->assertOk()
            ->assertSee('value="Analyste QA Produit"', false)
            ->assertSee('value="Atelier Produit Nord"', false)
            ->assertSee('Valider les parcours utilisateurs et documenter les anomalies prioritaires.')
            ->assertSee('Tests fonctionnels, communication, Jira')
            ->assertSeeInOrder(array_column(config('cv_templates'), 'label'))
            ->assertSee('2 avec photo optionnelle');
    }

    public function test_candidate_can_preview_and_download_principal_cv_pdf(): void
    {
        $candidate = $this->createCandidate([
            'email' => 'principal-pdf@example.com',
        ]);

        $profile = CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
            'telephone' => '5141234567',
            'ville' => 'Montreal',
            'logiciels' => 'Laravel, PHP, SQL',
            'langues_competences' => 'Gestion de projets web, communication, analyse.',
        ]);

        CvExperience::create([
            'cv_profile_id' => $profile->id,
            'periode' => '2022 - Aujourd hui',
            'poste' => 'Developpeuse full stack',
            'entreprise' => 'Studio Horizon',
            'description' => 'Conception et livraison de produits web.',
            'ordre' => 0,
        ]);

        $this->actingAs($candidate)
            ->get(route('cv.principal.inline'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($candidate)
            ->get(route('cv.principal.download'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_candidate_can_save_a_principal_cv_design_and_reuse_it_for_personalization(): void
    {
        $candidate = $this->createCandidate([
            'email' => 'principal-design@example.com',
            'profile_photo_path' => 'default_profile.jpg',
        ]);

        $profile = CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
            'telephone' => '5141234567',
            'ville' => 'Montreal',
        ]);

        $this->actingAs($candidate)
            ->postJson(route('cv.principal.design'), [
                'template_style' => 'signature',
                'include_photo' => true,
                'accent_color' => 'bordeaux',
                'font_style' => 'classic',
                'density' => 'airy',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'template_label' => 'Signature',
            ]);

        $profile->refresh();
        $this->assertSame('signature', $profile->design_options['template_style']);
        $this->assertTrue($profile->design_options['include_photo']);
        $this->assertSame('bordeaux', $profile->design_options['accent_color']);

        $this->actingAs($candidate)
            ->get(route('infos.cv'))
            ->assertOk()
            ->assertSee('Mon modèle principal :')
            ->assertSee('Signature')
            ->assertSee('Enregistrer comme modèle principal');

        $this->actingAs($candidate)
            ->get(route('cv.personalization.form'))
            ->assertOk()
            ->assertSee('value="signature"', false)
            ->assertSee('id="template-signature"', false)
            ->assertSee('id="template-signature" value="signature" class="peer sr-only" data-supports-photo="1" checked', false);

        $this->actingAs($candidate)
            ->get(route('cv.principal.inline'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_candidate_cv_personalization_rejects_invalid_display_options(): void
    {
        $candidate = $this->createCandidate();

        CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
            'telephone' => '5141234567',
        ]);

        $this->actingAs($candidate)->from(route('cv.personalization.form'))->post(route('cv.personalization.generate'), [
            'offer_title' => 'Developpeuse Laravel',
            'offer_details' => 'Nous recherchons une developpeuse Laravel capable de livrer des interfaces fiables.',
            'template_style' => 'unknown_template',
            'accent_color' => 'neon',
            'page_limit' => 9,
            'sections_present' => 1,
            'sections' => ['salary'],
        ])
            ->assertRedirect(route('cv.personalization.form'))
            ->assertSessionHasErrors(['template_style', 'accent_color', 'page_limit', 'sections.0']);
    }

    public function test_candidate_can_upload_source_cv_from_cv_builder(): void
    {
        Storage::fake('private');

        $candidate = $this->createCandidate();

        $response = $this->actingAs($candidate)->postJson(route('cv.upload-source'), [
            'cv' => UploadedFile::fake()->create('source-cv.pdf', 64, 'application/pdf'),
        ]);

        $response
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonPath('filename', fn ($filename) => str_starts_with($filename, 'source_'.$candidate->id.'_'))
            ->assertJsonPath('path', fn ($path) => str_starts_with($path, 'cvs-source/source_'.$candidate->id.'_'));

        $candidate->refresh();

        $this->assertNotNull($candidate->cv);
        $this->assertStringStartsWith('cvs-source/source_'.$candidate->id.'_', $candidate->cv);
        Storage::disk('private')->assertExists($candidate->cv);
    }

    public function test_candidate_without_cv_profile_is_redirected_to_builder_before_cv_personalization(): void
    {
        $candidate = $this->createCandidate();

        $this->actingAs($candidate)
            ->get(route('cv.personalization.form'))
            ->assertRedirect(route('infos.cv'))
            ->assertSessionHas('error', 'Veuillez compléter votre profil CV avant de personnaliser.');
    }

    public function test_candidate_profile_rejects_invalid_sector_skill_and_salary_values(): void
    {
        $candidate = $this->createCandidate();

        $this->actingAs($candidate)
            ->postJson(route('user.profile.update'), [
                'name' => 'Martin',
                'prenom' => 'Camille',
                'email' => $candidate->email,
                'sector_id' => 999,
                'experience_years' => 99,
                'salary_expectation_min' => -1,
                'skills' => [999],
                'skill_levels' => [999 => 'maitre'],
                'skill_years' => [999 => 99],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'sector_id',
                'experience_years',
                'salary_expectation_min',
                'skills.0',
                'skill_levels.999',
                'skill_years.999',
            ]);
    }
}

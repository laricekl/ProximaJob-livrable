<?php

namespace Tests\Feature;

use App\Mail\NewsletterCampaignMail;
use App\Models\CandidateSector;
use App\Models\CandidateSkill;
use App\Models\JobOfferSkill;
use App\Models\Postulation;
use App\Models\User;
use App\Models\UserAbonnement;
use App\Services\JobMatchingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Prism\Prism\Prism;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;

/**
 * Lot 2 — consentements stockés (conditions, infolettre LCAP, matching
 * automatique, traitement IA), annulation d'abonnement jusqu'au terme
 * et purge de conservation.
 */
class ConsentementsLot2Test extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    private function candidatPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Martin',
            'prenom' => 'Camille',
            'email' => 'camille-consent@example.com',
            'telephone' => '5145550011',
            'adresse' => '123 rue du Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'age_attestation' => '1',
            'terms' => '1',
        ], $overrides);
    }

    private function entreprisePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Martin',
            'prenom' => 'Claire',
            'email' => 'claire-consent@entreprise.example.com',
            'telephone' => '5145550012',
            'adresse' => '123 rue du Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'company_name' => 'Studio Consentement',
            'neq' => '1234567891',
            'age_attestation' => '1',
            'terms' => '1',
        ], $overrides);
    }

    // ------------------------------------------------- conditions / inscription

    public function test_candidate_registration_without_terms_is_refused_server_side(): void
    {
        Mail::fake();
        $payload = $this->candidatPayload(['newsletter' => '1']);
        unset($payload['terms']);

        $this->from('/register')->post('/register', $payload)
            ->assertSessionHasErrors('terms');

        $this->assertDatabaseMissing('users', ['email' => 'camille-consent@example.com']);
    }

    public function test_candidate_registration_stores_terms_and_newsletter_consent(): void
    {
        Mail::fake();

        $this->post('/register', $this->candidatPayload(['newsletter' => '1']))
            ->assertRedirect(route('register', absolute: false));

        $user = User::where('email', 'camille-consent@example.com')->firstOrFail();
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('consentements.terms_version'), $user->terms_version);
        $this->assertNotNull($user->newsletter_consent_at);
        // Matching et IA : défaut OFF, jamais présumés à l'inscription.
        $this->assertNull($user->auto_matching_consent_at);
        $this->assertNull($user->ai_processing_consent_at);

        // Sans la case infolettre : aucun consentement stocké.
        $this->post('/register', $this->candidatPayload([
            'email' => 'sans-newsletter@example.com',
            'telephone' => '5145550013',
        ]))->assertRedirect(route('register', absolute: false));

        $sans = User::where('email', 'sans-newsletter@example.com')->firstOrFail();
        $this->assertNotNull($sans->terms_accepted_at);
        $this->assertNull($sans->newsletter_consent_at);
    }

    public function test_enterprise_registration_requires_terms_and_stores_consent(): void
    {
        Mail::fake();
        $payload = $this->entreprisePayload();
        unset($payload['terms']);

        $this->from(route('entreprise.register'))
            ->post(route('register.entreprise'), $payload)
            ->assertSessionHasErrors('terms');
        $this->assertDatabaseMissing('users', ['email' => 'claire-consent@entreprise.example.com']);

        $this->post(route('register.entreprise'), $this->entreprisePayload(['newsletter' => '1']))
            ->assertRedirect(route('enterprise.verification.notice', absolute: false));

        $user = User::where('email', 'claire-consent@entreprise.example.com')->firstOrFail();
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('consentements.terms_version'), $user->terms_version);
        $this->assertNotNull($user->newsletter_consent_at);
    }

    private function mockSocialiteUser(string $email): void
    {
        config([
            'services.google.client_id' => 'configured',
            'services.google.client_secret' => 'configured',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);

        $socialUser = new class($email)
        {
            public array $user = ['email_verified' => true];

            public function __construct(private string $email) {}

            public function getId()
            {
                return 'google-consent-1';
            }

            public function getEmail()
            {
                return $this->email;
            }

            public function getName()
            {
                return 'Social Consent';
            }

            public function getAvatar()
            {
                return null;
            }
        };

        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($socialUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_oauth_registration_without_acceptance_creates_no_account(): void
    {
        // Redirection register sans acceptation : refusée avant le fournisseur.
        config([
            'services.google.client_id' => 'configured',
            'services.google.client_secret' => 'configured',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
        $this->get(route('auth.social.redirect', ['provider' => 'google', 'mode' => 'register']))
            ->assertRedirect(route('register'))
            ->assertSessionHas('error');

        // Callback direct sans acceptation en session : aucun compte créé.
        $this->mockSocialiteUser('oauth-sans-consent@example.com');
        $this->withSession(['oauth_mode' => 'register', 'oauth_role' => 'candidat'])
            ->get('/auth/google/callback')
            ->assertRedirect(route('register'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'oauth-sans-consent@example.com']);
    }

    public function test_oauth_registration_with_acceptance_stores_timestamps(): void
    {
        $this->mockSocialiteUser('oauth-avec-consent@example.com');

        $this->withSession([
            'oauth_mode' => 'register',
            'oauth_role' => 'candidat',
            'oauth_terms_accepted_at' => now()->toDateTimeString(),
            'oauth_terms_version' => config('consentements.terms_version'),
            'oauth_age_attested_at' => now()->toDateTimeString(),
            'oauth_newsletter_consent_at' => now()->toDateTimeString(),
        ])->get('/auth/google/callback');

        $user = User::where('email', 'oauth-avec-consent@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('consentements.terms_version'), $user->terms_version);
        $this->assertNotNull($user->newsletter_consent_at);
        $this->assertNull($user->auto_matching_consent_at);
        $this->assertNull($user->ai_processing_consent_at);
    }

    // ------------------------------------------------------------- infolettre

    private function marketingUser(): User
    {
        $marketing = User::factory()->create([
            'email' => 'marketing-consent@example.com',
            'email_verified_at' => now(),
            'status' => 'Actif',
        ]);
        $marketing->syncRoles(['Marketing']);

        return $marketing;
    }

    private function sendCampaign(User $marketing): void
    {
        $this->actingAs($marketing)->post(route('admin.newsletters.store'), [
            'sujet' => 'Campagne consentement',
            'contenu' => 'Contenu de la campagne',
            'audience' => 'tous',
            'action' => 'envoyer',
        ])->assertRedirect(route('admin.newsletters'));
    }

    public function test_newsletter_only_reaches_consented_users_and_unsubscribe_stops_it(): void
    {
        Mail::fake();
        $marketing = $this->marketingUser();
        $consented = $this->createCandidate([
            'email' => 'consenti@example.com',
            'newsletter_consent_at' => now(),
        ], false);
        $this->createCandidate(['email' => 'non-consenti@example.com'], false);

        $this->sendCampaign($marketing);

        // Un seul destinataire : celui qui a consenti.
        Mail::assertQueued(NewsletterCampaignMail::class, 1);
        Mail::assertQueued(NewsletterCampaignMail::class, function ($mail) use ($consented) {
            return $mail->hasTo('consenti@example.com')
                && $mail->unsubscribeUrl !== null
                && str_contains($mail->unsubscribeUrl, '/newsletter/desinscription/'.$consented->id)
                && str_contains($mail->unsubscribeUrl, 'signature=');
        });
        Mail::assertNotQueued(NewsletterCampaignMail::class, fn ($mail) => $mail->hasTo('non-consenti@example.com'));

        // HTML du courriel : lien de désinscription, motif fondé sur le
        // consentement, identification et adresse postale à compléter.
        $html = (new NewsletterCampaignMail(
            'Sujet',
            'Contenu',
            URL::signedRoute('newsletter.unsubscribe', ['user' => $consented->id]),
        ))->render();
        $this->assertStringContainsString('Se désinscrire', $html);
        $this->assertStringContainsString('/newsletter/desinscription/'.$consented->id, $html);
        $this->assertStringContainsString('vous avez consenti', $html);
        $this->assertStringContainsString("[À COMPLÉTER PAR L'ÉQUIPE : adresse postale]", $html);

        // Lien non signé : refusé.
        $this->get('/newsletter/desinscription/'.$consented->id)->assertForbidden();

        // Désinscription : confirmation puis retrait immédiat.
        $signed = URL::signedRoute('newsletter.unsubscribe', ['user' => $consented->id]);
        $this->get($signed)->assertOk()->assertSee('Confirmer la désinscription');
        $this->assertNotNull($consented->fresh()->newsletter_consent_at);
        $this->post($signed)->assertRedirect(route('newsletter.unsubscribe.done'));
        $this->assertNull($consented->fresh()->newsletter_consent_at);

        // Campagne suivante : plus personne ne la reçoit.
        Mail::fake();
        $this->sendCampaign($marketing);
        Mail::assertNothingQueued();
    }

    // ------------------------------------------- matching / IA / consentements

    private function createEligiblePair(array $candidateAttributes = []): array
    {
        $candidate = $this->createCandidate($candidateAttributes);
        CandidateSector::create([
            'candidate_id' => $candidate->id,
            'experience_years' => 3,
        ]);

        $references = $this->createHiringReferences();
        $offer = $this->createOfferFor(attributes: ['required_experience' => '2-3 ans']);

        JobOfferSkill::create([
            'job_offer_id' => $offer->id,
            'skill_id' => $references['technicalSkill']->id,
            'skill_type' => 'technical',
            'is_required' => true,
        ]);
        JobOfferSkill::create([
            'job_offer_id' => $offer->id,
            'skill_id' => $references['methodologicalSkill']->id,
            'skill_type' => 'methodological',
            'is_required' => true,
        ]);
        CandidateSkill::create([
            'candidate_id' => $candidate->id,
            'skill_id' => $references['technicalSkill']->id,
            'level' => 'avance',
        ]);

        return [$candidate, $offer, $references];
    }

    public function test_auto_matching_requires_opt_in_and_opt_out_stops_it(): void
    {
        Storage::fake('private');
        [$candidate, $offer, $references] = $this->createEligiblePair();
        $service = app(JobMatchingService::class);

        // Sans opt-in : aucune candidature automatique, même éligible.
        $results = $service->processAutoMatching();
        $this->assertSame(0, $results['applications_created']);
        $this->assertSame(0, Postulation::where('user_id', $candidate->id)->count());

        // Page des consentements : mention du transfert hors Québec.
        $this->actingAs($candidate)->get(route('user.consentements'))
            ->assertOk()
            ->assertSee('Matching automatique')
            ->assertSee('extérieur du Québec');

        // Opt-in via les interrupteurs du profil candidat.
        $this->actingAs($candidate)->post(route('user.consentements.update'), [
            'auto_matching' => '1',
        ])->assertRedirect(route('user.consentements'));
        $this->assertNotNull($candidate->fresh()->auto_matching_consent_at);
        $this->assertNull($candidate->fresh()->ai_processing_consent_at);

        $results = $service->processAutoMatching();
        $this->assertSame(1, $results['applications_created']);
        $this->assertSame(1, Postulation::where('user_id', $candidate->id)
            ->where('offre_id', $offer->id)
            ->where('autopostulation', true)->count());

        // Opt-out : une nouvelle offre éligible ne crée plus rien.
        $this->actingAs($candidate)->post(route('user.consentements.update'), [])
            ->assertRedirect(route('user.consentements'));
        $this->assertNull($candidate->fresh()->auto_matching_consent_at);

        $offer2 = $this->createOfferFor(attributes: ['required_experience' => '2-3 ans']);
        JobOfferSkill::create([
            'job_offer_id' => $offer2->id,
            'skill_id' => $references['technicalSkill']->id,
            'skill_type' => 'technical',
            'is_required' => true,
        ]);
        JobOfferSkill::create([
            'job_offer_id' => $offer2->id,
            'skill_id' => $references['methodologicalSkill']->id,
            'skill_type' => 'methodological',
            'is_required' => true,
        ]);

        $results = $service->processAutoMatching();
        $this->assertSame(0, $results['applications_created']);
        $this->assertSame(1, Postulation::where('user_id', $candidate->id)->count());
    }

    public function test_cv_import_without_ai_consent_makes_no_provider_call(): void
    {
        Storage::fake('private');
        config([
            'prism.providers.deepseek.api_key' => 'cle-test',
            'prism.providers.gemini.api_key' => 'cle-test',
        ]);
        $candidate = $this->createCandidate([], false);
        Storage::disk('private')->put(
            'cvs-source/cv-consent.txt',
            "Camille Martin\ncamille-import@example.com\n514 555 0199\nH2X 1Y4"
        );
        $candidate->forceFill(['cv' => 'cvs-source/cv-consent.txt'])->save();

        // Sans consentement IA : fallback regex local, zéro appel fournisseur.
        $fake = Prism::fake();
        $this->actingAs($candidate)->postJson(route('cv.import-uploaded'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('ai_consented', false)
            ->assertJsonPath('fields.email_cv', 'camille-import@example.com');
        $fake->assertCallCount(0);

        // Avec consentement : les fournisseurs sont bien appelés
        // (réponses vides du fake -> fallback regex après les appels).
        $candidate->forceFill(['ai_processing_consent_at' => now()])->save();
        $fake = Prism::fake();
        $this->actingAs($candidate)->postJson(route('cv.import-uploaded'))
            ->assertOk()
            ->assertJsonPath('ai_consented', true);
        $fake->assertCallCount(2);
    }

    // ------------------------------------------------------- annulation abo

    public function test_enterprise_cancellation_keeps_access_until_term(): void
    {
        $entrepriseUser = $this->createEnterprise(['email' => 'annulation-entreprise@example.com']);
        $subscription = UserAbonnement::where('user_id', $entrepriseUser->id)
            ->where('status', 'Actif')->firstOrFail();
        $dateFinAvant = $subscription->date_fin->toDateString();

        // Texte de confirmation explicite sur la page des abonnements.
        $this->actingAs($entrepriseUser)->get(route('entreprise.abonnements'))
            ->assertOk()
            ->assertSee('aucun remboursement automatique', false)
            ->assertSee('accès restera actif jusqu’au', false);

        $this->actingAs($entrepriseUser)
            ->post(route('entreprise.abonnements.cancel'))
            ->assertRedirect(route('entreprise.abonnements'))
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'accès reste actif jusqu’au'));

        $fresh = $subscription->fresh();
        $this->assertSame('Annulé', $fresh->status);
        $this->assertSame($dateFinAvant, $fresh->date_fin->toDateString());
        // Accès maintenu jusqu'au terme déjà payé.
        $this->assertTrue($entrepriseUser->fresh()->hasCurrentPlan('Entreprise'));
    }

    public function test_candidate_cancellation_keeps_access_until_term(): void
    {
        $candidate = $this->createCandidate(['email' => 'annulation-candidat@example.com']);
        $subscription = UserAbonnement::where('user_id', $candidate->id)
            ->where('status', 'Actif')->firstOrFail();
        $dateFinAvant = $subscription->date_fin->toDateString();

        $this->actingAs($candidate)
            ->post(route('abonnements.cancel'))
            ->assertRedirect(route('user.abonnement'));

        $fresh = $subscription->fresh();
        $this->assertSame('Annulé', $fresh->status);
        $this->assertSame($dateFinAvant, $fresh->date_fin->toDateString());
        $this->assertTrue($candidate->fresh()->hasCurrentPlan('Pro'));
    }

    // -------------------------------------------------------------- purge

    public function test_purge_deletes_old_notifications_and_expired_tokens_keeps_recent(): void
    {
        Carbon::setTestNow('2026-12-18 12:00:00');
        try {
            $candidate = $this->createCandidate([], false);
            $inactive = User::factory()->create([
                'email' => 'inactif-ancien@example.com',
                'created_at' => now()->subMonths(30),
                'last_login_at' => null,
            ]);

            foreach ([['vieille', now()->subMonths(13)], ['recente', now()->subMonth()]] as [$title, $date]) {
                DB::table('notifications')->insert([
                    'user_id' => $candidate->id,
                    'role' => 'candidat',
                    'title' => $title,
                    'message' => 'message',
                    'is_read' => false,
                    'created_at' => $date,
                    'updated_at' => $date,
                ]);
            }
            DB::table('password_reset_tokens')->insert([
                ['email' => 'vieux@example.com', 'token' => 'x', 'created_at' => now()->subDays(30)],
                ['email' => 'recent@example.com', 'token' => 'y', 'created_at' => now()->subHour()],
            ]);
            DB::table('email_verifications')->insert([
                ['email' => 'vieux@example.com', 'token' => 'x', 'created_at' => now()->subDays(30)],
                ['email' => 'recent@example.com', 'token' => 'y', 'created_at' => now()->subHour()],
            ]);

            // Simulation : rien n'est supprimé.
            $this->artisan('donnees:purger', ['--dry-run' => true])->assertExitCode(0);
            $this->assertSame(2, DB::table('notifications')->count());

            $this->artisan('donnees:purger')->assertExitCode(0);

            $this->assertSame(['recente'], DB::table('notifications')->pluck('title')->all());
            $this->assertSame(['recent@example.com'], DB::table('password_reset_tokens')->pluck('email')->all());
            $this->assertSame(['recent@example.com'], DB::table('email_verifications')->pluck('email')->all());
            // Compte inactif : rapport seulement, jamais supprimé.
            $this->assertDatabaseHas('users', ['id' => $inactive->id]);
        } finally {
            Carbon::setTestNow();
        }
    }
}

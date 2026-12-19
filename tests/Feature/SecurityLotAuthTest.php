<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationMail;
use App\Models\EmailVerification;
use App\Models\Entreprise;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;

/**
 * Lot auth de l'audit de sécurité du 2026-12-18 : G1 (énumération),
 * G2 (rate-limiting), G3 (tokens hachés), G4 (pas d'auto-connexion),
 * G5 (sessions invalidées), G6 (politique mot de passe entreprise),
 * G11 (re-vérification au changement d'adresse), G16 (doublons
 * d'entreprise normalisés, partie inscription).
 */
class SecurityLotAuthTest extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    private function candidatPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Martin',
            'prenom' => 'Camille',
            'email' => 'camille@example.com',
            'telephone' => '5145550001',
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
            'email' => 'claire@entreprise.example.com',
            'telephone' => '5145550002',
            'adresse' => '123 rue du Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'company_name' => 'Studio Horizon',
            'neq' => '1234567890',
            'age_attestation' => '1',
            'terms' => '1',
        ], $overrides);
    }

    // ---------- G1 : énumération ----------

    public function test_check_email_oracle_is_removed(): void
    {
        $this->createCandidate(['email' => 'connu@example.com']);

        $this->postJson('/check-email', ['email' => 'connu@example.com'])->assertNotFound();
        $this->postJson('/check-email', ['email' => 'inconnu@example.com'])->assertNotFound();
    }

    public function test_forgot_password_response_is_identical_for_known_and_unknown_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'connu@example.com']);

        $known = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'connu@example.com']);
        $unknown = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'inconnu@example.com']);

        $known->assertRedirect('/forgot-password')->assertSessionHasNoErrors();
        $unknown->assertRedirect('/forgot-password')->assertSessionHasNoErrors();
        $this->assertSame(session('status'), $known->getSession()->get('status'));
        $this->assertStringContainsString('Si un compte est associé', (string) $unknown->getSession()->get('status'));

        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    public function test_resend_verification_response_is_generic(): void
    {
        Mail::fake();
        $pending = User::factory()->create([
            'email' => 'attente@example.com',
            'email_verified_at' => null,
            'status' => 'email_verification_pending',
        ]);
        User::factory()->create(['email' => 'verifie@example.com', 'email_verified_at' => now()]);

        $messages = [];
        foreach (['inconnu@example.com', 'verifie@example.com', 'attente@example.com'] as $email) {
            $response = $this->from('/email/verify')
                ->post(route('enterprise.verification.resend'), ['email' => $email]);
            $response->assertSessionHasNoErrors();
            $messages[] = $response->getSession()->get('message');
        }

        $this->assertSame($messages[0], $messages[1]);
        $this->assertSame($messages[0], $messages[2]);
        // Seul le compte réellement en attente reçoit un courriel.
        Mail::assertSent(EmailVerificationMail::class, 1);
        Mail::assertSent(EmailVerificationMail::class, fn ($mail) => $mail->hasTo($pending->email));
    }

    public function test_registration_duplicate_email_or_phone_gives_generic_message(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'deja@example.com', 'telephone' => '5145559999']);
        $avant = User::count();

        // Courriel déjà inscrit
        $this->from('/register')
            ->post('/register', $this->candidatPayload(['email' => 'deja@example.com']))
            ->assertSessionHasErrors('inscription')
            ->assertSessionDoesntHaveErrors(['email', 'telephone']);

        // Téléphone déjà inscrit, courriel nouveau : même message générique
        $this->from('/register')
            ->post('/register', $this->candidatPayload(['telephone' => '5145559999']))
            ->assertSessionHasErrors('inscription')
            ->assertSessionDoesntHaveErrors(['email', 'telephone']);

        $this->assertSame($avant, User::count());
    }

    // ---------- G2 : rate-limiting ----------

    public function test_forgot_password_is_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => 'x@example.com'])->assertStatus(302);
        }

        $this->post('/forgot-password', ['email' => 'x@example.com'])->assertStatus(429);
    }

    public function test_sensitive_routes_have_throttle_middleware(): void
    {
        $router = app('router');
        $expected = [
            'register' => null, // POST sans nom, vérifié ci-dessous par URI
            'register.entreprise' => 'throttle:10,1',
            'password.email' => 'throttle:5,1',
            'password.store' => 'throttle:5,1',
            'password.confirm' => null,
            'password.update' => 'throttle:5,1',
            'auth.social.redirect' => 'throttle:20,1',
            'auth.social.callback' => 'throttle:10,1',
            'candidatures.store' => 'throttle:10,1',
            'cv.personalization.generate' => 'throttle:5,1',
            'cv.import-uploaded' => 'throttle:5,1',
            'offres.searchia' => 'throttle:20,1',
            'verification.custom.verify' => 'throttle:10,1',
            'profile.change-password' => 'throttle:5,1',
        ];

        foreach ($expected as $name => $middleware) {
            if ($middleware === null) {
                continue;
            }
            $this->assertContains(
                $middleware,
                $router->getRoutes()->getByName($name)->gatherMiddleware(),
                "Route {$name} sans {$middleware}"
            );
        }

        // POST /register et POST /confirm-password (routes sans nom distinct)
        $byUri = collect($router->getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('POST', $r->methods(), true))
            ->keyBy(fn ($r) => $r->uri());
        $this->assertContains('throttle:10,1', $byUri['register']->gatherMiddleware());
        $this->assertContains('throttle:5,1', $byUri['confirm-password']->gatherMiddleware());
    }

    public function test_login_throttle_floor_cannot_be_disabled_by_admin_setting(): void
    {
        SecuritySetting::create(array_merge(
            SecuritySetting::getDefaultSettings(),
            ['brute_force_protection' => false]
        ));
        $user = User::factory()->create(['email' => 'cible@example.com']);

        // Plancher : 20 échecs/minute même réglage désactivé.
        $key = Str::transliterate(Str::lower('cible@example.com').'|127.0.0.1');
        for ($i = 0; $i < 20; $i++) {
            RateLimiter::hit($key);
        }

        $this->from('/login')
            ->post('/login', ['email' => 'cible@example.com', 'password' => 'mauvais-mot-de-passe'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $errors = session('errors')->get('email');
        $this->assertStringNotContainsString('identifiants', implode(' ', $errors));
    }

    // ---------- G3 + G4 : token haché, pas d'auto-connexion ----------

    public function test_verification_token_is_stored_hashed_and_verify_does_not_auto_login(): void
    {
        Mail::fake();

        $this->post('/register', $this->candidatPayload())->assertRedirect(route('register', absolute: false));

        $mail = Mail::sent(EmailVerificationMail::class)->first();
        $this->assertNotNull($mail);
        $plain = $mail->token;

        $stored = EmailVerification::where('email', 'camille@example.com')->value('token');
        $this->assertSame(hash('sha256', $plain), $stored);
        $this->assertNotSame($plain, $stored);

        // G4 : cliquer le lien vérifie mais ne connecte pas.
        $this->get('/verify-email/'.$plain)
            ->assertRedirect(route('login', absolute: false))
            ->assertSessionHas('success');
        $this->assertGuest();
        $this->assertNotNull(User::where('email', 'camille@example.com')->value('email_verified_at'));
        $this->assertDatabaseMissing('email_verifications', ['email' => 'camille@example.com']);
    }

    public function test_legacy_plaintext_token_no_longer_verifies(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => null,
            'status' => 'Actif',
        ]);
        $user->syncRoles(['candidat']);
        // Ancien format en clair (avant G3) : ne doit plus fonctionner,
        // les liens en circulation expirent sous 24 h.
        EmailVerification::create([
            'email' => $user->email,
            'token' => 'ancien-token-en-clair',
            'created_at' => now(),
        ]);

        $this->get('/verify-email/ancien-token-en-clair')->assertRedirect();
        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verify_email_get_is_throttled(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->get('/verify-email/token-invalide-'.$i)->assertStatus(302);
        }

        $this->get('/verify-email/token-invalide-11')->assertStatus(429);
    }

    // ---------- G5 : sessions invalidées ----------

    private function insertSessionRow(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => 'x',
            'last_activity' => now()->timestamp,
        ]);
    }

    public function test_password_update_invalidates_other_sessions(): void
    {
        $user = User::factory()->create(['password' => Hash::make('CurrentPass123!')]);
        $this->insertSessionRow($user, 'autre-session-volee');

        $this->actingAs($user)
            ->putJson(route('password.update'), [
                'current_password' => 'CurrentPass123!',
                'password' => 'NewSecurePass456!',
                'password_confirmation' => 'NewSecurePass456!',
            ])
            ->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => 'autre-session-volee']);
        $this->assertTrue(Hash::check('NewSecurePass456!', $user->fresh()->password));
    }

    public function test_password_reset_invalidates_all_sessions(): void
    {
        $user = User::factory()->create();
        $this->insertSessionRow($user, 'session-avant-reset');
        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSecurePass456!',
            'password_confirmation' => 'NewSecurePass456!',
        ])->assertRedirect(route('login', absolute: false));

        $this->assertDatabaseMissing('sessions', ['id' => 'session-avant-reset']);
        $this->assertTrue(Hash::check('NewSecurePass456!', $user->fresh()->password));
    }

    // ---------- G6 : politique mot de passe entreprise ----------

    public function test_enterprise_registration_uses_same_password_defaults_as_candidate(): void
    {
        Mail::fake();
        // Durcit la politique par défaut comme en production : si
        // l'entreprise gardait son ancien min:8, ce mot de passe passerait.
        PasswordRule::defaults(
            fn () => PasswordRule::min(12)->mixedCase()->numbers()->symbols()
        );

        $this->from(route('entreprise.register'))
            ->post(route('register.entreprise'), $this->entreprisePayload([
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]))
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'claire@entreprise.example.com']);
    }

    // ---------- G11 : changement d'adresse ----------

    public function test_profile_email_change_unverifies_and_sends_verification(): void
    {
        Mail::fake();
        $user = $this->createCandidate(['email' => 'avant@example.com']);

        $this->actingAs($user)
            ->patch('/profile', ['name' => 'Camille Martin', 'email' => 'apres@example.com'])
            ->assertRedirect('/profile')
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('apres@example.com', $user->email);
        $this->assertNull($user->email_verified_at);

        Mail::assertSent(EmailVerificationMail::class, fn ($mail) => $mail->hasTo('apres@example.com'));
        $plain = Mail::sent(EmailVerificationMail::class)->first()->token;
        $this->assertSame(
            hash('sha256', $plain),
            EmailVerification::where('email', 'apres@example.com')->value('token')
        );
    }

    public function test_candidate_profile_update_email_change_unverifies_and_sends_verification(): void
    {
        Mail::fake();
        $user = $this->createCandidate(['email' => 'avant2@example.com']);

        $this->actingAs($user)
            ->postJson(route('user.profile.update'), [
                'name' => 'Martin',
                'prenom' => 'Camille',
                'email' => 'apres2@example.com',
            ])
            ->assertOk();

        $this->assertNull($user->fresh()->email_verified_at);
        Mail::assertSent(EmailVerificationMail::class, fn ($mail) => $mail->hasTo('apres2@example.com'));
    }

    public function test_enterprise_email_change_unverifies_and_reverification_keeps_approval(): void
    {
        Mail::fake();
        $user = $this->createEnterprise(['email' => 'contact@studio.example.com']);

        $this->actingAs($user)
            ->patch(route('entreprise.settings.update'), [
                'company_name' => 'Entreprise QA',
                'name' => 'Alex Entreprise',
                'email' => 'nouveau@studio.example.com',
            ])
            ->assertRedirect(route('profile.edit', absolute: false));

        $this->assertNull($user->fresh()->email_verified_at);
        Mail::assertSent(EmailVerificationMail::class, fn ($mail) => $mail->hasTo('nouveau@studio.example.com'));

        // Re-vérification en étant connecté : l'approbation admin et le
        // statut ne sont pas rétrogradés en « pending ».
        $plain = Mail::sent(EmailVerificationMail::class)->first()->token;
        $this->actingAs($user->fresh())
            ->get('/verify-email/'.$plain)
            ->assertRedirect(route('welcome', absolute: false));

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame('approved', $user->fresh()->entreprise->status);
    }

    // ---------- G16 : doublons d'entreprise normalisés ----------

    public function test_enterprise_registration_refuses_normalized_duplicate_name_and_neq(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        Entreprise::unguarded(fn () => Entreprise::create([
            'user_id' => $owner->id,
            'company_name' => 'Studio Horizon',
            'neq' => '1234567890',
            'status' => 'approved',
        ]));

        // Même nom, casse/espaces/ponctuation différents
        $this->from(route('entreprise.register'))
            ->post(route('register.entreprise'), $this->entreprisePayload([
                'company_name' => '  STUDIO — horizon ',
                'neq' => '9999999999',
            ]))
            ->assertSessionHasErrors('company_name');

        // Homoglyphe cyrillique (о) dans le nom
        $this->from(route('entreprise.register'))
            ->post(route('register.entreprise'), $this->entreprisePayload([
                'email' => 'autre@entreprise.example.com',
                'company_name' => "Studi\u{043E} Horizon",
                'neq' => '8888888888',
            ]))
            ->assertSessionHasErrors('company_name');

        // Même NEQ, formatage différent, nom différent
        $this->from(route('entreprise.register'))
            ->post(route('register.entreprise'), $this->entreprisePayload([
                'email' => 'troisieme@entreprise.example.com',
                'company_name' => 'Autre Studio',
                'neq' => '1234 567-890',
            ]))
            ->assertSessionHasErrors('neq');

        $this->assertSame(1, Entreprise::count());
    }
}

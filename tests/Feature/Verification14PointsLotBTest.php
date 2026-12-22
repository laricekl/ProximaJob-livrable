<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\Entreprise;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Models\UserAbonnement;
use App\Services\Payments\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;

/**
 * Lot B de la vérification « 14 points » : points 6 à 9.
 * Audit par exécution seulement — aucune correction dans ce fichier.
 * Tout est local : fausse signature Stripe calculée avec un secret de
 * test, aucune vraie clé, aucun appel réseau.
 *
 * Point 6 : simuler un paiement.
 * Point 7 : code promo / boost / essai gratuit réutilisable.
 * Point 8 : se créer admin à l'inscription (mass assignment).
 * Point 9 : deviner le code de connexion / énumération.
 */
class LotBFakePaymentGateway implements PaymentGateway
{
    public function createCheckoutSession(UserAbonnement $subscription): array
    {
        return ['id' => 'cs_lotb_checkout', 'url' => 'https://checkout.stripe.test/pay/cs_lotb_checkout'];
    }

    public function parseWebhookEvent(string $payload, string $signature): array
    {
        throw new \LogicException('Le webhook doit passer par la vraie passerelle (vérification de signature).');
    }
}

class Verification14PointsLotBTest extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_lotb_secret_de_test_local';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'stripe.secret' => 'sk_test_lotb_fake',
            'stripe.webhook_secret' => self::WEBHOOK_SECRET,
            'stripe.currency' => 'cad',
        ]);
        Mail::fake();
    }

    // ------------------------------------------------------------------
    // Helpers point 6
    // ------------------------------------------------------------------

    private function pendingSubscription(User $user, float $amount = 49, string $planName = 'Plan LotB', string $sessionId = 'cs_lotb_1'): UserAbonnement
    {
        $plan = Abonnement::create([
            'nom' => $planName,
            'duree' => 30,
            'montant' => $amount,
            'description' => 'Plan de test LotB.',
            'actif' => true,
        ]);

        return UserAbonnement::unguarded(fn () => UserAbonnement::create([
            'user_id' => $user->id,
            'abonnement_id' => $plan->id,
            'date_debut' => now(),
            'date_fin' => now()->addDays(30),
            'status' => 'En attente',
            'stripe_checkout_session_id' => $sessionId,
        ]));
    }

    private function webhookPayload(UserAbonnement $subscription, array $objectOverrides = []): string
    {
        $object = array_merge([
            'id' => 'cs_lotb_1',
            'payment_intent' => 'pi_lotb_1',
            'payment_status' => 'paid',
            'amount_total' => 4900,
            'currency' => 'cad',
            'metadata' => ['user_abonnement_id' => (string) $subscription->id],
        ], $objectOverrides);

        return json_encode([
            'id' => 'evt_lotb_1',
            'type' => 'checkout.session.completed',
            'data' => ['object' => $object],
        ]);
    }

    private function sign(string $payload, ?int $timestamp = null, string $secret = self::WEBHOOK_SECRET): string
    {
        $timestamp ??= now()->timestamp;

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }

    private function postWebhookRaw(string $payload, ?string $signature)
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($signature !== null) {
            $server['HTTP_STRIPE_SIGNATURE'] = $signature;
        }

        return $this->call('POST', route('stripe.webhook'), [], [], [], $server, $payload);
    }

    // ------------------------------------------------------------------
    // Point 6 — simuler un paiement
    // ------------------------------------------------------------------

    public function test_p6_webhook_sans_signature_ou_signature_fausse_refuse(): void
    {
        $user = $this->createCandidate([], false);
        $subscription = $this->pendingSubscription($user);
        $payload = $this->webhookPayload($subscription);

        // Signature absente.
        $this->postWebhookRaw($payload, null)->assertBadRequest();
        $this->assertSame('En attente', $subscription->fresh()->status);

        // Signature inventée.
        $this->postWebhookRaw($payload, 't='.now()->timestamp.',v1='.str_repeat('a', 64))
            ->assertBadRequest();
        $this->assertSame('En attente', $subscription->fresh()->status);

        // Signature calculée avec un autre secret.
        $this->postWebhookRaw($payload, $this->sign($payload, secret: 'whsec_secret_attaquant'))
            ->assertBadRequest();
        $this->assertSame('En attente', $subscription->fresh()->status);
    }

    public function test_p6_payload_falsifie_apres_signature_refuse(): void
    {
        $user = $this->createCandidate([], false);
        $subscription = $this->pendingSubscription($user);

        // L'attaquant signe (avec un secret quelconque) un payload à 1 $,
        // puis tente de réutiliser une signature valide sur un autre corps.
        $cheapPayload = $this->webhookPayload($subscription, ['amount_total' => 100]);
        $fullPayload = $this->webhookPayload($subscription, ['amount_total' => 4900]);
        $signatureForCheap = $this->sign($cheapPayload);

        $this->postWebhookRaw($fullPayload, $signatureForCheap)->assertBadRequest();
        $this->assertSame('En attente', $subscription->fresh()->status);
    }

    public function test_p6_evenement_signe_mais_montant_devise_statut_ou_session_falsifies_ne_active_pas(): void
    {
        $user = $this->createCandidate([], false);
        $subscription = $this->pendingSubscription($user);

        $attacks = [
            'montant 1 $ au lieu de 49 $' => ['amount_total' => 100],
            'montant absent' => ['amount_total' => null],
            'devise USD au lieu de CAD' => ['currency' => 'usd'],
            'paiement non encaissé (unpaid)' => ['payment_status' => 'unpaid'],
            'session Checkout étrangère' => ['id' => 'cs_session_d_un_autre'],
        ];

        foreach ($attacks as $label => $overrides) {
            $payload = $this->webhookPayload($subscription, $overrides);
            // Signature VALIDE (comme si Stripe envoyait l'événement) :
            // c'est la confrontation au forfait qui doit refuser.
            $this->postWebhookRaw($payload, $this->sign($payload))->assertOk();
            $this->assertSame('En attente', $subscription->fresh()->status, "Attaque non bloquée : {$label}");
        }
    }

    public function test_p6_evenement_valide_active_puis_rejeu_sans_prolongation_et_rejeu_perime_refuse(): void
    {
        $user = $this->createCandidate([], false);
        $subscription = $this->pendingSubscription($user);
        $payload = $this->webhookPayload($subscription);

        $this->postWebhookRaw($payload, $this->sign($payload))->assertOk();
        $fresh = $subscription->fresh();
        $this->assertSame('Actif', $fresh->status);
        $this->assertSame('pi_lotb_1', $fresh->stripe_payment_intent_id);

        // Prolongation manuelle : un rejeu frais du même événement
        // (renvoi Stripe) ne doit ni prolonger ni écraser date_fin.
        $fresh->forceFill(['date_fin' => now()->addDays(10)])->save();
        $this->postWebhookRaw($payload, $this->sign($payload))->assertOk();
        $this->assertTrue($subscription->fresh()->date_fin->isSameDay(now()->addDays(10)));

        // Rejeu d'un événement capturé il y a 1 h (signature correcte
        // pour son horodatage, mais hors tolérance Stripe de 5 min).
        $staleSignature = $this->sign($payload, now()->subHour()->timestamp);
        $this->postWebhookRaw($payload, $staleSignature)->assertBadRequest();
        $this->assertTrue($subscription->fresh()->date_fin->isSameDay(now()->addDays(10)));
    }

    public function test_p6_retour_checkout_success_sans_paiement_ne_active_pas(): void
    {
        $user = $this->createCandidate([], false);
        $subscription = $this->pendingSubscription($user);

        // Simuler le retour navigateur de Stripe sans avoir payé.
        $this->actingAs($user)
            ->get(route('paiement.succes').'?session_id=cs_lotb_1')
            ->assertRedirect();
        $this->assertSame('En attente', $subscription->fresh()->status);

        $this->actingAs($user)->get(route('paiement.annule'))->assertRedirect();
        $this->assertSame('En attente', $subscription->fresh()->status);

        // Invité : même la page de succès exige une connexion.
        auth()->logout();
        $this->get(route('paiement.succes').'?session_id=cs_lotb_1')
            ->assertRedirect(route('login'));
        $this->assertSame('En attente', $subscription->fresh()->status);
    }

    public function test_p6_checkout_avec_montant_falsifie_ne_active_pas_et_ignore_les_champs(): void
    {
        $this->app->instance(PaymentGateway::class, new LotBFakePaymentGateway);
        $user = $this->createCandidate([], false);
        $subscription = $this->pendingSubscription($user);

        $this->actingAs($user)->postJson(route('paiement.checkout', $subscription), [
            'acceptation_conditions' => 1,
            'montant' => 0.01,
            'amount' => 1,
            'amount_total' => 1,
            'currency' => 'usd',
            'status' => 'Actif',
            'promo_code' => 'GRATUIT100',
        ])->assertOk()->assertJsonPath('success', true);

        $fresh = $subscription->fresh();
        $this->assertSame('En attente', $fresh->status);
        $this->assertSame('cs_lotb_checkout', $fresh->stripe_checkout_session_id);
        $this->assertEquals(49, (float) $fresh->abonnement->montant);
    }

    public function test_p6_activation_sans_payer_par_les_autres_routes_refusee(): void
    {
        // Candidat : souscrire directement à un plan payant (49 $) en
        // falsifiant montant/statut doit être refusé (candidats = gratuit).
        $candidate = $this->createCandidate([], false);
        $paidPlan = Abonnement::create([
            'nom' => 'Pro LotB', 'duree' => 30, 'montant' => 49,
            'description' => 'Payant.', 'actif' => true,
        ]);
        $this->actingAs($candidate)->postJson(route('abonnements.souscrire'), [
            'abonnement_id' => $paidPlan->id,
            'montant' => 0,
            'status' => 'Actif',
            'date_fin' => now()->addYears(10)->toDateString(),
        ])->assertStatus(422);
        $this->assertSame(0, UserAbonnement::where('user_id', $candidate->id)->count());

        // Entreprise : souscrire au plan Entreprise (399 $) crée une
        // demande « En attente », jamais un accès actif sans paiement.
        $enterpriseUser = $this->createEnterprise([], [], false);
        $enterprisePlan = Abonnement::create([
            'nom' => 'Entreprise', 'duree' => 365, 'montant' => 399,
            'description' => 'Entreprise.', 'actif' => true,
        ]);
        $this->actingAs($enterpriseUser)->post(route('entreprise.abonnements.souscrire'), [
            'abonnement_id' => $enterprisePlan->id,
            'montant' => 0,
            'status' => 'Actif',
            'promo_code' => 'GRATUIT100',
        ])->assertRedirect();
        $enterpriseSub = UserAbonnement::where('user_id', $enterpriseUser->id)->firstOrFail();
        $this->assertSame('En attente', $enterpriseSub->status);

        // Route d'activation admin appelée par un non-admin.
        $this->actingAs($candidate)
            ->patch(route('admin.user-subscriptions.activate', $enterpriseSub))
            ->assertForbidden();
        $this->assertSame('En attente', $enterpriseSub->fresh()->status);

        $this->actingAs($enterpriseUser)
            ->patch(route('admin.user-subscriptions.activate', $enterpriseSub))
            ->assertForbidden();
        $this->assertSame('En attente', $enterpriseSub->fresh()->status);
    }

    // ------------------------------------------------------------------
    // Point 7 — code promo / boost / essai gratuit réutilisable
    // ------------------------------------------------------------------

    public function test_p7_aucun_systeme_de_code_promo_boost_ou_essai_dans_routes_et_tables(): void
    {
        // Preuve d'absence côté routes : le seul match est la page
        // « Promotions » entreprise (GET, module non activé).
        $matches = collect(Route::getRoutes())->filter(function ($route) {
            return preg_match('/promo|coupon|boost|trial|essai/i', $route->uri().' '.($route->getName() ?? ''));
        });
        foreach ($matches as $route) {
            $this->assertSame('entreprise/promotion', $route->uri());
            $this->assertContains('GET', $route->methods());
            $this->assertNotContains('POST', $route->methods());
        }
        $this->assertNotEmpty($matches, 'La page Promotions (inactive) doit exister comme seul match.');

        // Preuve d'absence côté base : aucune table dédiée.
        foreach (['coupons', 'promo_codes', 'codes_promo', 'promotions', 'boosts', 'trials', 'essais_gratuits'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "Table inattendue : {$table}");
        }

        // La page elle-même annonce le module non activé, et aucun
        // POST d'achat/boost n'est accepté dessus.
        $enterpriseUser = $this->createEnterprise([], [], false);
        $this->actingAs($enterpriseUser)->get(route('entreprise.promotion'))
            ->assertOk()
            ->assertSee('pas encore activée');
        $this->actingAs($enterpriseUser)->post(route('entreprise.promotion'), [
            'promo_code' => 'GRATUIT100', 'boost' => 1,
        ])->assertStatus(405);
    }

    public function test_p7_champs_promo_boost_trial_ignores_a_la_souscription_entreprise(): void
    {
        $enterpriseUser = $this->createEnterprise([], [], false);
        $plan = Abonnement::create([
            'nom' => 'Entreprise', 'duree' => 365, 'montant' => 399,
            'description' => 'Entreprise.', 'actif' => true,
        ]);

        // « Utiliser » le même code fictif de toutes les façons possibles.
        $this->actingAs($enterpriseUser)->post(route('entreprise.abonnements.souscrire'), [
            'abonnement_id' => $plan->id,
            'promo_code' => 'GRATUIT100',
            'code_promo' => 'GRATUIT100',
            'coupon' => 'GRATUIT100',
            'boost' => 1,
            'trial' => 1,
            'essai_gratuit' => 1,
            'reduction' => 100,
        ])->assertRedirect();

        $sub = UserAbonnement::where('user_id', $enterpriseUser->id)->firstOrFail();
        $this->assertSame('En attente', $sub->status);
        $this->assertEquals(399, (float) $sub->abonnement->montant);
    }

    public function test_p7_plan_gratuit_candidat_non_reutilisable_en_boucle(): void
    {
        // Le seul « gratuit » est le plan Découverte candidat (0 $,
        // décision produit : candidats gratuits). Il ne doit pas
        // pouvoir être réclamé en boucle pour prolonger l'accès.
        $candidate = $this->createCandidate([], false);
        $freePlan = Abonnement::create([
            'nom' => 'Decouverte LotB', 'duree' => 30, 'montant' => 0,
            'description' => 'Gratuit.', 'actif' => true,
        ]);

        $this->actingAs($candidate)->postJson(route('abonnements.souscrire'), [
            'abonnement_id' => $freePlan->id, 'promo_code' => 'GRATUIT100',
        ])->assertOk();
        $sub = UserAbonnement::where('user_id', $candidate->id)->firstOrFail();
        $this->assertSame('Actif', $sub->status);
        $dateFin = $sub->date_fin->copy();

        // Deuxième réclamation immédiate : refusée, pas de prolongation.
        $this->actingAs($candidate)->postJson(route('abonnements.souscrire'), [
            'abonnement_id' => $freePlan->id,
        ])->assertStatus(422);

        // Annuler puis réclamer aussitôt : refusé aussi (accès maintenu
        // jusqu'au terme, pas de second abonnement en parallèle).
        $this->actingAs($candidate)->post(route('abonnements.cancel'))->assertRedirect();
        $this->assertSame('Annulé', $sub->fresh()->status);
        $this->assertTrue($sub->fresh()->date_fin->equalTo($dateFin));

        $this->actingAs($candidate)->postJson(route('abonnements.souscrire'), [
            'abonnement_id' => $freePlan->id,
        ])->assertStatus(422);
        $this->assertSame(1, UserAbonnement::where('user_id', $candidate->id)->count());
    }

    // ------------------------------------------------------------------
    // Point 8 — se créer admin (mass assignment)
    // ------------------------------------------------------------------

    private function privilegedPayload(): array
    {
        return [
            'id' => 999999,
            'role' => 'admin',
            'roles' => ['admin'],
            'is_admin' => 1,
            'status' => 'Actif',
            'is_active' => 1,
            'email_verified_at' => now()->toDateTimeString(),
            'two_factor_confirmed_at' => now()->toDateTimeString(),
        ];
    }

    public function test_p8_inscription_candidat_avec_champs_privilegies_ne_cree_pas_admin(): void
    {
        $this->post('/register', array_merge([
            'name' => 'Attaquant',
            'prenom' => 'LotB',
            'email' => 'attaquant-candidat@example.test',
            'telephone' => '5145550199',
            'adresse' => '1 rue Attaque',
            'password' => 'MotDePasseLotB123!',
            'password_confirmation' => 'MotDePasseLotB123!',
            'age_attestation' => '1',
            'terms' => '1',
        ], $this->privilegedPayload()))->assertRedirect(route('register', absolute: false));

        $user = User::where('email', 'attaquant-candidat@example.test')->firstOrFail();
        $this->assertNotSame(999999, $user->id);
        $this->assertSame(['candidat'], $user->getRoleNames()->all());
        $this->assertFalse($user->hasRole('admin'));
        $this->assertFalse((bool) $user->is_active);
        $this->assertNull($user->email_verified_at);
        $this->assertGuest();
    }

    public function test_p8_inscription_entreprise_avec_champs_privilegies_ne_cree_pas_admin_ni_entreprise_validee(): void
    {
        $this->post(route('register.entreprise'), array_merge([
            'name' => 'Attaquant',
            'prenom' => 'LotB',
            'email' => 'attaquant-entreprise@example.test',
            'telephone' => '5145550198',
            'adresse' => '1 rue Attaque',
            'password' => 'MotDePasseLotB123!',
            'password_confirmation' => 'MotDePasseLotB123!',
            'company_name' => 'Entreprise Attaque LotB',
            'neq' => '9999999999',
            'age_attestation' => '1',
            'terms' => '1',
            // Champs privilégiés de l'entreprise elle-même.
            'entreprise_status' => 'approved',
            'verified_at' => now()->toDateTimeString(),
            'is_featured' => 1,
        ], $this->privilegedPayload()))->assertRedirect(route('enterprise.verification.notice', absolute: false));

        $user = User::where('email', 'attaquant-entreprise@example.test')->firstOrFail();
        $this->assertNotSame(999999, $user->id);
        $this->assertSame(['entreprise'], $user->getRoleNames()->all());
        $this->assertFalse($user->hasRole('admin'));
        $this->assertFalse((bool) $user->is_active);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('email_verification_pending', $user->status);

        $entreprise = Entreprise::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('email_verification_pending', $entreprise->getRawOriginal('status'));
        $this->assertNull($entreprise->verified_at);
        $this->assertGuest();
    }

    public function test_p8_mise_a_jour_profil_candidat_avec_champs_privilegies_sans_effet(): void
    {
        $candidate = $this->createCandidate([], false);
        $before = [
            'status' => $candidate->status,
            'is_active' => (bool) $candidate->is_active,
            'verified' => $candidate->email_verified_at?->toDateTimeString(),
        ];
        $attack = array_merge($this->privilegedPayload(), [
            'status' => 'Suspendu',
            'is_active' => 0,
            'email_verified_at' => null,
        ]);

        // PATCH /profile (ProfileController@update)
        $this->actingAs($candidate)->patch(route('profile.update'), array_merge([
            'name' => 'Martin',
            'email' => $candidate->email,
        ], $attack))->assertRedirect(route('profile.edit'));

        // POST /user/profile/update (UserController@update)
        $this->actingAs($candidate)->post(route('user.profile.update'), array_merge([
            'name' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
            'telephone' => '5145550100',
            'adresse' => '2 rue Test',
        ], $attack))->assertOk();

        $fresh = $candidate->fresh();
        $this->assertSame(['candidat'], $fresh->getRoleNames()->all());
        $this->assertFalse($fresh->hasRole('admin'));
        $this->assertSame($before['status'], $fresh->status);
        $this->assertSame($before['is_active'], (bool) $fresh->is_active);
        $this->assertSame($before['verified'], $fresh->email_verified_at?->toDateTimeString());
    }

    public function test_p8_mise_a_jour_profil_entreprise_avec_champs_privilegies_sans_effet(): void
    {
        $enterpriseUser = $this->createEnterprise(
            [],
            ['status' => 'approved', 'verified_at' => now()->subDays(5), 'neq' => '1234567890'],
            false
        );
        $entrepriseBefore = $enterpriseUser->entreprise->fresh();
        $attack = array_merge($this->privilegedPayload(), [
            'status' => 'approved',
            'verified_at' => now()->toDateTimeString(),
            'is_featured' => 1,
        ]);

        // POST /entreprise/profile/update (UserController@update)
        $this->actingAs($enterpriseUser)->post(route('entreprise.profile.update'), array_merge([
            'name' => 'Entreprise QA',
            'prenom' => 'Alex',
            'email' => $enterpriseUser->email,
            'telephone' => '5145550101',
            'adresse' => '3 rue Test',
        ], $attack))->assertOk();

        // PATCH /entreprise/parametres (ProfileController@updateEnterprise)
        $this->actingAs($enterpriseUser)->patch(route('entreprise.settings.update'), array_merge([
            'company_name' => 'Entreprise QA',
            'name' => 'Entreprise QA',
            'email' => $enterpriseUser->email,
            'telephone' => '5145550101',
            'adresse' => '3 rue Test',
            'neq' => '1234567890',
        ], $attack))->assertRedirect(route('profile.edit'));

        $freshUser = $enterpriseUser->fresh();
        $this->assertSame(['entreprise'], $freshUser->getRoleNames()->all());
        $this->assertFalse($freshUser->hasRole('admin'));

        $freshEntreprise = $entrepriseBefore->fresh();
        $this->assertSame('approved', $freshEntreprise->getRawOriginal('status'));
        $this->assertSame(
            $entrepriseBefore->verified_at->toDateTimeString(),
            $freshEntreprise->verified_at->toDateTimeString()
        );
    }

    // ------------------------------------------------------------------
    // Point 9 — deviner le code de connexion / énumération
    // ------------------------------------------------------------------

    public function test_p9_login_rate_limite_apres_5_echecs_meme_avec_bon_mot_de_passe(): void
    {
        $user = $this->createCandidate(['email' => 'victime-login@example.test'], false);

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/login', [
                'email' => $user->email, 'password' => 'mauvais-mot-de-passe-'.$i,
            ])->assertStatus(401);
        }

        // 6e tentative : bloquée, même avec le bon mot de passe.
        $this->postJson('/login', [
            'email' => $user->email, 'password' => 'password',
        ])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_p9_login_message_identique_compte_connu_ou_inconnu(): void
    {
        $user = $this->createCandidate(['email' => 'connu-login@example.test'], false);

        $known = $this->postJson('/login', [
            'email' => $user->email, 'password' => 'mauvais-mot-de-passe',
        ])->assertStatus(401);
        $unknown = $this->postJson('/login', [
            'email' => 'inconnu-login@example.test', 'password' => 'mauvais-mot-de-passe',
        ])->assertStatus(401);

        $this->assertSame($known->json('message'), $unknown->json('message'));
    }

    public function test_p9_2fa_admin_code_devine_bloque_par_throttle(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin-2fa-lotb@example.test',
            'email_verified_at' => now(),
            'status' => 'Actif',
            'password' => Hash::make('SecureAdmin123!'),
        ]);
        $admin->syncRoles(['admin']);
        SecuritySetting::firstOrCreate([], SecuritySetting::getDefaultSettings())
            ->update(['enable_2fa' => true]);

        // Bon mot de passe admin : pas de session, défi 2FA seulement.
        $this->post(route('admin.login.post'), [
            'email' => $admin->email, 'password' => 'SecureAdmin123!',
        ])->assertRedirect(route('admin.2fa.form'))->assertSessionHas('admin_2fa');
        $this->assertGuest();

        $challenge = [
            'user_id' => $admin->id,
            'code_hash' => Hash::make('654321'),
            'expires_at' => now()->addMinutes(10)->timestamp,
            'remember' => false,
        ];

        for ($i = 1; $i <= 5; $i++) {
            $this->withSession(['admin_2fa' => $challenge])
                ->post(route('admin.2fa.verify'), ['code' => '00000'.$i])
                ->assertSessionHasErrors('code');
            $this->assertGuest();
        }

        // 6e essai dans la minute : throttle (5/min), même code correct refusé.
        $this->withSession(['admin_2fa' => $challenge])
            ->post(route('admin.2fa.verify'), ['code' => '654321'])
            ->assertStatus(429);
        $this->assertGuest();
    }

    public function test_p9_mot_de_passe_oublie_reponse_identique_et_throttle(): void
    {
        $user = $this->createCandidate(['email' => 'connu-reset@example.test'], false);

        // Extraire le message tout de suite : le magasin de session est
        // partagé entre les requêtes du test, le lire après coup
        // comparerait la dernière réponse à elle-même.
        $knownStatus = $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()
            ->getSession()->get('status');
        $unknownStatus = $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'inconnu-reset@example.test'])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()
            ->getSession()->get('status');

        $this->assertNotNull($knownStatus);
        $this->assertSame($knownStatus, $unknownStatus);

        // Throttle 5/min : 3 demandes déjà faites, la 6e est bloquée.
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => 'x'.$i.'@example.test'])
                ->assertStatus(302);
        }
        $this->post('/forgot-password', ['email' => 'x9@example.test'])
            ->assertStatus(429);
    }

    public function test_p9_reset_avec_jeton_devine_ne_change_pas_le_mot_de_passe(): void
    {
        $user = $this->createCandidate(['email' => 'victime-reset@example.test'], false);

        $this->from('/reset-password/jeton-devine')
            ->post('/reset-password', [
                'token' => str_repeat('a', 64),
                'email' => $user->email,
                'password' => 'NouveauMotDePasse123!',
                'password_confirmation' => 'NouveauMotDePasse123!',
            ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    /**
     * ATTENDU SÉCURISÉ : la réponse à un reset avec jeton invalide ne
     * doit pas révéler si le compte existe (même exigence que G1 sur
     * forgot-password / inscription / renvoi de vérification).
     */
    public function test_p9_reset_jeton_invalide_ne_doit_pas_reveler_si_le_compte_existe(): void
    {
        $user = $this->createCandidate(['email' => 'connu-reset2@example.test'], false);

        // L'attaquant crée d'abord un vrai jeton pour l'adresse cible
        // via « mot de passe oublié » (réponse générique), puis soumet
        // un jeton deviné : si la réponse diffère selon que le compte
        // existe, c'est un oracle d'énumération.
        $this->post('/forgot-password', ['email' => $user->email])->assertStatus(302);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);

        $payload = fn (string $email) => [
            'token' => str_repeat('b', 64),
            'email' => $email,
            'password' => 'NouveauMotDePasse123!',
            'password_confirmation' => 'NouveauMotDePasse123!',
        ];

        // Extraction immédiate (session partagée entre requêtes du test).
        $knownMessage = $this->from('/reset-password/x')
            ->post('/reset-password', $payload($user->email))
            ->getSession()->get('errors')?->first('email');
        $unknownMessage = $this->from('/reset-password/x')
            ->post('/reset-password', $payload('inconnu-reset2@example.test'))
            ->getSession()->get('errors')?->first('email');
        $this->assertNotNull($knownMessage, 'Aucune erreur email pour le compte connu : le test serait vide.');
        $this->assertNotNull($unknownMessage, 'Aucune erreur email pour le compte inconnu : le test serait vide.');

        $this->assertSame(
            $knownMessage,
            $unknownMessage,
            "Énumération : compte existant = « {$knownMessage} » vs compte inconnu = « {$unknownMessage} »"
        );
    }

    public function test_p9_verification_courriel_jeton_devine_refuse_et_throttle(): void
    {
        $user = User::factory()->create([
            'email' => 'non-verifie-lotb@example.test',
            'email_verified_at' => null,
            'status' => 'email_verification_pending',
            'is_active' => false,
        ]);
        $user->syncRoles(['candidat']);

        for ($i = 1; $i <= 10; $i++) {
            $this->get('/verify-email/'.str_repeat('c', 59).$i)
                ->assertRedirect(route('verification.notice'));
        }
        // 11e essai dans la minute : throttle 10/min.
        $this->get('/verify-email/'.str_repeat('d', 60))->assertStatus(429);

        $fresh = $user->fresh();
        $this->assertNull($fresh->email_verified_at);
        $this->assertFalse((bool) $fresh->is_active);
        $this->assertGuest();
    }

    public function test_p9_renvoi_verification_reponse_identique_connu_inconnu_verifie(): void
    {
        $pending = User::factory()->create([
            'email' => 'en-attente-lotb@example.test',
            'email_verified_at' => null,
            'status' => 'email_verification_pending',
            'is_active' => false,
        ]);
        $pending->syncRoles(['candidat']);
        $verified = $this->createCandidate(['email' => 'deja-verifie-lotb@example.test'], false);

        $messages = [];
        foreach ([$pending->email, 'inconnu-lotb@example.test', $verified->email] as $email) {
            $response = $this->from('/resend-verification')
                ->post('/resend-verification', ['email' => $email])
                ->assertRedirect('/resend-verification')->assertSessionHasNoErrors();
            $messages[] = $response->getSession()->get('success');
        }

        $this->assertSame($messages[0], $messages[1]);
        $this->assertSame($messages[0], $messages[2]);
    }

    public function test_p9_inscription_doublon_message_generique_email_ou_telephone(): void
    {
        $existing = $this->createCandidate([
            'email' => 'deja-inscrit-lotb@example.test',
            'telephone' => '5145550177',
        ], false);

        $base = [
            'name' => 'Test', 'prenom' => 'LotB', 'adresse' => '1 rue Test',
            'password' => 'MotDePasseLotB123!',
            'password_confirmation' => 'MotDePasseLotB123!',
            'age_attestation' => '1', 'terms' => '1',
        ];

        $dupEmailMessage = $this->from('/register')->post('/register', array_merge($base, [
            'email' => $existing->email, 'telephone' => '5145550166',
        ]))->assertSessionHasErrors('inscription')
            ->getSession()->get('errors')->first('inscription');

        $dupPhoneMessage = $this->from('/register')->post('/register', array_merge($base, [
            'email' => 'nouveau-lotb@example.test', 'telephone' => $existing->telephone,
        ]))->assertSessionHasErrors('inscription')
            ->getSession()->get('errors')->first('inscription');

        $this->assertNotNull($dupEmailMessage);
        $this->assertSame($dupEmailMessage, $dupPhoneMessage);
    }
}

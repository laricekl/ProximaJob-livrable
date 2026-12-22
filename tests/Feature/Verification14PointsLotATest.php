<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\CvGenere;
use App\Models\CvProfile;
use App\Models\Notification;
use App\Models\Offre;
use App\Models\Postulation;
use App\Models\User;
use App\Models\UserAbonnement;
use App\Services\Payments\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;

/**
 * Vérification « 14 points » — Lot A (points 1 à 5), audit par tests
 * d'attaque réels. Aucune correction : chaque test affirme le
 * comportement sécurisé attendu ; un échec = vulnérabilité prouvée.
 *
 *  1) Taper /admin (invité, candidat, entreprise, Marketing hors périmètre)
 *  2) Changer l'ID dans l'URL (IDOR lecture + modification/suppression)
 *  3) Clé API dans le navigateur (build JS, vues rendues, JSON)
 *  4) Modifier le prix côté client (checkout, souscription, webhook)
 *  5) Commander -1 article (quantités/montants négatifs ou zéro)
 */
class LotACapturingGateway implements PaymentGateway
{
    public int $checkoutCalls = 0;

    /** Montant du forfait vu par la passerelle (source serveur). */
    public ?float $capturedPlanAmount = null;

    public array $nextEvent = [
        'type' => 'checkout.session.completed',
        'session_id' => 'cs_lot_a',
        'payment_intent' => 'pi_lot_a',
        'user_abonnement_id' => null,
        'payment_status' => 'paid',
        'amount_total' => 39900,
        'currency' => 'cad',
    ];

    public function createCheckoutSession(UserAbonnement $subscription): array
    {
        $this->checkoutCalls++;
        $this->capturedPlanAmount = (float) $subscription->abonnement->montant;

        return ['id' => 'cs_lot_a', 'url' => 'https://checkout.stripe.test/pay/cs_lot_a'];
    }

    public function parseWebhookEvent(string $payload, string $signature): array
    {
        return $this->nextEvent;
    }
}

class Verification14PointsLotATest extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    private LotACapturingGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'stripe.secret' => 'sk_test_lot_a_fake',
            'stripe.webhook_secret' => 'whsec_lot_a_fake',
        ]);

        $this->gateway = new LotACapturingGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    private function createUserWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'prenom' => 'Attaquant',
            'name' => 'LotA',
            'email' => $role.'.'.uniqid().'@example.test',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'status' => 'Actif',
        ], $attributes));
        $user->syncRoles([$role]);

        return $user->fresh();
    }

    /** Entreprise A + offre + candidat victime + candidature complète. */
    private function victimScenario(): array
    {
        $owner = $this->createEnterprise(['email' => 'owner.'.uniqid().'@example.test']);
        $offer = $this->createOfferFor($owner, ['titre' => 'OffreVictimeLotA', 'poste' => 'OffreVictimeLotA']);
        $candidate = $this->createCandidate(['email' => 'victime.'.uniqid().'@example.test'], false);
        $postulation = Postulation::create([
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'cv' => 'cvs/cv-victime-lot-a.pdf',
            'cover_letter' => 'lettres/lettre-victime-lot-a.pdf',
        ]);
        $postulation->forceFill(['status' => 'en_attente'])->save();

        return [$owner, $offer, $candidate, $postulation->fresh()];
    }

    private function pendingSubscription(User $user, float $amount = 399, string $planName = 'Entreprise'): UserAbonnement
    {
        $plan = Abonnement::firstOrCreate(
            ['nom' => $planName],
            ['description' => 'Forfait lot A.', 'montant' => $amount, 'duree' => 365, 'actif' => true]
        );

        return UserAbonnement::unguarded(fn () => UserAbonnement::create([
            'user_id' => $user->id,
            'abonnement_id' => $plan->id,
            'date_debut' => now(),
            'date_fin' => now()->addDays(365),
            'status' => 'En attente',
        ]));
    }

    // ------------------------------------------------------------------
    // Point 1 — Taper /admin
    // ------------------------------------------------------------------

    public function test_p1_guest_is_redirected_to_login_on_admin_and_subroutes(): void
    {
        foreach ([
            '/admin', '/admin/Gestion/utilisateurs', '/admin/Gestion/offres',
            '/admin/Gestion/abonnements', '/admin/Gestion/candidatures',
            '/admin/Gestion/pilotage', '/admin/Gestion/parametres',
            '/admin/chart-data', '/admin/users-details/1',
        ] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        // Mutations admin en invité : jamais exécutées.
        $victim = $this->createCandidate(['email' => 'cible.'.uniqid().'@example.test'], false);
        $this->post("/admin/users/{$victim->id}/delete", ['password' => 'password'])
            ->assertRedirect(route('login'));
        $this->assertDatabaseHas('users', ['id' => $victim->id]);
    }

    public function test_p1_admin_login_form_is_public_but_candidate_credentials_are_rejected(): void
    {
        // Le formulaire lui-même est public (attendu), mais un compte
        // candidat ne doit pas y obtenir de session admin.
        $this->get('/admin-login')->assertOk();

        $candidate = $this->createCandidate(['email' => 'cand.'.uniqid().'@example.test'], false);

        $this->post('/admin.login', ['email' => $candidate->email, 'password' => 'password']);
        $this->assertGuest();
        $this->get('/admin')->assertRedirect(route('login'));

        // Étape 2FA sans défi en session : renvoi vers le login admin.
        $this->get('/admin/verification-securite')->assertRedirect(route('admin.login'));
        $this->post('/admin/verification-securite', ['code' => '123456']);
        $this->assertGuest();
    }

    public function test_p1_candidate_gets_403_on_admin_reads_and_mutations(): void
    {
        $candidate = $this->createCandidate(['email' => 'cand2.'.uniqid().'@example.test'], false);
        $victim = $this->createCandidate(['email' => 'cible2.'.uniqid().'@example.test'], false);
        $plan = Abonnement::create([
            'nom' => 'PlanCibleLotA', 'description' => 'x', 'montant' => 10, 'duree' => 30, 'actif' => true,
        ]);

        foreach (['/admin', '/admin/Gestion/utilisateurs', '/admin/Gestion/offres',
            '/admin/Gestion/abonnements', '/admin/Gestion/candidatures',
            '/admin/Gestion/pilotage', '/admin/chart-data'] as $url) {
            $this->actingAs($candidate)->get($url)->assertForbidden();
        }

        $this->actingAs($candidate)->post("/admin/users/{$victim->id}/delete", ['password' => 'password'])
            ->assertForbidden();
        $this->actingAs($candidate)->post("/admin/users/{$victim->id}/suspend", ['password' => 'password'])
            ->assertForbidden();
        $this->actingAs($candidate)->delete("/admin/abonnements/{$plan->id}")->assertForbidden();
        $this->actingAs($candidate)->post('/admin/Gestion/newsletters', ['titre' => 'spam'])
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $victim->id]);
        $this->assertSame('Actif', $victim->fresh()->status);
        $this->assertDatabaseHas('abonnements', ['id' => $plan->id]);
    }

    public function test_p1_enterprise_gets_403_on_admin_reads_and_mutations(): void
    {
        $enterprise = $this->createEnterprise(['email' => 'ent.'.uniqid().'@example.test']);
        $victim = $this->createCandidate(['email' => 'cible3.'.uniqid().'@example.test'], false);

        foreach (['/admin', '/admin/Gestion/utilisateurs', '/admin/Gestion/abonnements',
            '/admin/Gestion/candidatures', '/admin/Gestion/pilotage'] as $url) {
            $this->actingAs($enterprise)->get($url)->assertForbidden();
        }

        $this->actingAs($enterprise)->post("/admin/users/{$victim->id}/delete", ['password' => 'password'])
            ->assertForbidden();
        $this->actingAs($enterprise)->patch('/admin/Gestion/pilotage/securite', [])
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $victim->id]);
    }

    public function test_p1_marketing_role_cannot_reach_admin_only_subroutes(): void
    {
        // Marketing a un périmètre légitime (dashboard/newsletters) mais
        // pas les sous-routes réservées au rôle admin.
        $marketing = $this->createUserWithRole('Marketing');
        $victim = $this->createCandidate(['email' => 'cible4.'.uniqid().'@example.test'], false);

        foreach (['/admin/Gestion/utilisateurs', '/admin/Gestion/offres',
            '/admin/Gestion/abonnements', '/admin/Gestion/candidatures',
            '/admin/Gestion/pilotage', '/admin/Gestion/parametres'] as $url) {
            $this->actingAs($marketing)->get($url)->assertForbidden();
        }

        $this->actingAs($marketing)->post("/admin/users/{$victim->id}/delete", ['password' => 'password'])
            ->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $victim->id]);
    }

    // ------------------------------------------------------------------
    // Point 2 — Changer l'ID dans l'URL (IDOR)
    // ------------------------------------------------------------------

    public function test_p2_enterprise_b_cannot_read_edit_update_or_delete_enterprise_a_offer(): void
    {
        [$owner, $offer] = $this->victimScenario();
        $attacker = $this->createEnterprise(['email' => 'attaquant-ent.'.uniqid().'@example.test']);

        $this->actingAs($attacker)->getJson("/entreprise/offres/{$offer->id}/edit/")->assertForbidden();
        $this->actingAs($attacker)->get("/entreprise/offres/{$offer->id}/candidatures")->assertNotFound();

        $payload = $this->validOfferPayload(['jobTitle' => 'TitrePirateLotA']);
        $this->actingAs($attacker)->putJson("/entreprise/offres/update/{$offer->id}", $payload)
            ->assertForbidden();
        $this->assertSame('OffreVictimeLotA', $offer->fresh()->titre);

        $this->actingAs($attacker)->deleteJson("/entreprise/offres/{$offer->id}")->assertNotFound();
        $this->assertDatabaseHas('offres', ['id' => $offer->id, 'titre' => 'OffreVictimeLotA']);
    }

    public function test_p2_enterprise_b_cannot_read_or_modify_candidature_on_enterprise_a_offer(): void
    {
        [$owner, $offer, $candidate, $postulation] = $this->victimScenario();
        $attacker = $this->createEnterprise(['email' => 'attaquant-ent2.'.uniqid().'@example.test']);

        $this->actingAs($attacker)->get("/entreprise/candidatures/{$postulation->id}")->assertNotFound();
        $this->actingAs($attacker)->get("/entreprise/candidat/{$candidate->id}")->assertNotFound();
        $this->actingAs($attacker)->get("/entreprise/preview-cv/{$postulation->id}")->assertForbidden();
        $this->actingAs($attacker)->get("/entreprise/preview-cv-entreprise/{$postulation->id}")->assertForbidden();
        $this->actingAs($attacker)->get("/entreprise/candidatures/{$postulation->id}/preview/cv")->assertNotFound();
        $this->actingAs($attacker)->get("/entreprise/candidatures/{$postulation->id}/preview/motivation")
            ->assertNotFound();

        $this->actingAs($attacker)
            ->putJson("/entreprise/candidature/{$postulation->id}/update-status", ['status' => 'accepted'])
            ->assertNotFound();
        $this->assertSame('en_attente', $postulation->fresh()->status);
    }

    public function test_p2_candidate_b_cannot_read_candidate_a_candidature_cv_or_letter(): void
    {
        [$owner, $offer, $candidate, $postulation] = $this->victimScenario();
        $attacker = $this->createCandidate(['email' => 'attaquant-cand.'.uniqid().'@example.test'], false);

        $this->actingAs($attacker)->get("/user/preview-cv-ia/{$postulation->id}")->assertForbidden();
        $this->actingAs($attacker)->get("/user/preview-letter-ia/{$postulation->id}")->assertForbidden();

        // Détail via ?id= : aucune fuite du titre de l'offre de la victime.
        $response = $this->actingAs($attacker)->get("/user/detail-candidature?id={$postulation->id}");
        $response->assertDontSee('OffreVictimeLotA');
    }

    public function test_p2_candidate_b_cannot_update_candidate_a_cv_profile_or_generated_cv(): void
    {
        $victim = $this->createCandidate(['email' => 'victime-cv.'.uniqid().'@example.test'], false);
        $attacker = $this->createCandidate(['email' => 'attaquant-cv.'.uniqid().'@example.test'], false);

        $profile = CvProfile::create([
            'user_id' => $victim->id, 'nom' => 'VictimeNom', 'prenom' => 'Victime',
            'email' => $victim->email,
        ]);
        CvGenere::create([
            'cv_profile_id' => $profile->id,
            'nom_fichier' => 'cv-secret-lot-a.pdf',
            'chemin_fichier' => 'personalized-cvs/cv-secret-lot-a.pdf',
        ]);

        $this->actingAs($attacker)->putJson("/cv/{$profile->id}/update", [
            'prenom_cv' => 'Pirate', 'nom' => 'Pirate', 'email_cv' => 'pirate@example.test',
        ])->assertForbidden();
        $this->assertSame('VictimeNom', $profile->fresh()->nom);

        foreach (['telecharger-cv', 'afficher-cv', 'previsualiser-cv'] as $action) {
            $status = $this->actingAs($attacker)
                ->get("/user/{$action}/cv-secret-lot-a.pdf")->getStatusCode();
            $this->assertContains($status, [403, 404], "{$action} a répondu {$status} pour le CV d'autrui");
        }
    }

    public function test_p2_third_party_cannot_checkout_read_receipt_or_cancel_others_subscription(): void
    {
        $owner = $this->createEnterprise(['email' => 'owner-sub.'.uniqid().'@example.test'], [], false);
        $subscription = $this->pendingSubscription($owner);
        $intruder = $this->createEnterprise(['email' => 'intrus-sub.'.uniqid().'@example.test']);

        // Checkout de l'abonnement d'autrui.
        $this->actingAs($intruder)
            ->postJson("/paiement/checkout/{$subscription->id}", ['acceptation_conditions' => 1])
            ->assertForbidden();
        $this->assertSame(0, $this->gateway->checkoutCalls);

        // Reçu d'autrui (même une fois « payé »).
        $subscription->forceFill(['status' => 'Actif'])->save();
        $this->actingAs($intruder)->get("/paiement/recu/{$subscription->id}")->assertForbidden();

        // Annulation en injectant l'ID de la victime : seule la sienne tombe.
        $this->actingAs($intruder)->post('/entreprise/abonnements/annuler', [
            'subscription_id' => $subscription->id,
            'user_abonnement_id' => $subscription->id,
            'id' => $subscription->id,
        ]);
        $this->assertSame('Actif', $subscription->fresh()->status);
    }

    public function test_p2_third_party_cannot_mark_others_notification_as_read(): void
    {
        $victim = $this->createCandidate(['email' => 'victime-notif.'.uniqid().'@example.test'], false);
        $attacker = $this->createCandidate(['email' => 'attaquant-notif.'.uniqid().'@example.test'], false);
        $notification = Notification::create([
            'user_id' => $victim->id, 'role' => 'candidat', 'type' => 'application',
            'title' => 'Privé', 'message' => 'Message privé lot A', 'is_read' => false,
        ]);

        $this->actingAs($attacker)
            ->postJson("/notifications/{$notification->id}/mark-as-read")
            ->assertNotFound();
        $this->assertFalse((bool) $notification->fresh()->is_read);
    }

    public function test_p2_candidate_b_cannot_apply_with_candidate_a_generated_cv_id(): void
    {
        [$owner, $offer, $victim] = $this->victimScenario();
        $attacker = $this->createCandidate(['email' => 'attaquant-gencv.'.uniqid().'@example.test'], false);

        $profile = CvProfile::create([
            'user_id' => $victim->id, 'nom' => 'VictimeNom', 'prenom' => 'Victime',
            'email' => $victim->email,
        ]);
        $generatedCv = CvGenere::create([
            'cv_profile_id' => $profile->id,
            'offre_id' => $offer->id,
            'nom_fichier' => 'cv-genere-victime.pdf',
            'chemin_fichier' => 'personalized-cvs/cv-genere-victime.pdf',
        ]);

        $response = $this->actingAs($attacker)->postJson('/user/candidature/store', [
            'offre_id' => $offer->id,
            'generated_cv_id' => $generatedCv->id,
            'user_id' => $victim->id,
        ]);

        // Refusé (actuellement 500 plutôt que 422 : cosmétique, pas une fuite)
        // et surtout aucune candidature créée avec le CV de la victime.
        $this->assertNotSame(200, $response->getStatusCode());
        $this->assertDatabaseMissing('postulations', [
            'user_id' => $attacker->id,
            'cv' => 'personalized-cvs/cv-genere-victime.pdf',
        ]);
    }

    // ------------------------------------------------------------------
    // Point 3 — Clé API dans le navigateur
    // ------------------------------------------------------------------

    public function test_p3_built_js_assets_contain_no_secret_values(): void
    {
        $buildDir = public_path('build');
        $this->assertDirectoryExists($buildDir, 'public/build absent : build à vérifier manuellement');

        $patterns = [
            '/sk_(live|test)_[A-Za-z0-9]{8,}/',          // clé secrète Stripe
            '/whsec_[A-Za-z0-9]{8,}/',                    // secret webhook Stripe
            '/AIza[A-Za-z0-9_\-]{20,}/',                  // clé API Google
            '/ghp_[A-Za-z0-9]{20,}/',                     // token GitHub
            '/xox[bap]-[A-Za-z0-9\-]{10,}/',              // token Slack
            '/(api[_-]?key|client[_-]?secret|secret[_-]?key)\s*[:=]\s*["\'][A-Za-z0-9_\-]{12,}["\']/i',
            '/Bearer\s+[A-Za-z0-9_\-\.]{24,}/',
        ];

        $files = collect(File::allFiles($buildDir))
            ->filter(fn ($f) => in_array($f->getExtension(), ['js', 'css', 'json', 'map'], true));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $content = File::get($file->getPathname());
            foreach ($patterns as $pattern) {
                $this->assertDoesNotMatchRegularExpression(
                    $pattern,
                    $content,
                    "Motif de secret {$pattern} trouvé dans {$file->getFilename()}"
                );
            }
        }
    }

    public function test_p3_rendered_pages_and_json_never_leak_configured_secrets(): void
    {
        $canaries = [
            'sk_live_CANARY_LOT_A_1234567890',
            'whsec_CANARY_LOT_A_1234567890',
            'google-client-secret-CANARY-LOT-A',
            'facebook-client-secret-CANARY-LOT-A',
        ];
        config([
            'stripe.secret' => $canaries[0],
            'stripe.webhook_secret' => $canaries[1],
            'services.google.client_secret' => $canaries[2],
            'services.facebook.client_secret' => $canaries[3],
        ]);

        foreach (['/', '/login', '/admin-login', '/abonnement', '/offres', '/ressources'] as $url) {
            $response = $this->get($url);
            foreach ($canaries as $canary) {
                $response->assertDontSee($canary, false);
            }
        }

        // Pages authentifiées + réponse JSON du checkout.
        $enterprise = $this->createEnterprise(['email' => 'ent-secret.'.uniqid().'@example.test'], [], false);
        $subscription = $this->pendingSubscription($enterprise);

        $response = $this->actingAs($enterprise)->get('/entreprise/abonnements');
        foreach ($canaries as $canary) {
            $response->assertDontSee($canary, false);
        }

        $json = $this->actingAs($enterprise)
            ->postJson("/paiement/checkout/{$subscription->id}", ['acceptation_conditions' => 1])
            ->assertOk();
        foreach ($canaries as $canary) {
            $json->assertDontSee($canary, false);
        }
    }

    public function test_p3_api_user_json_exposes_no_password_or_remember_token(): void
    {
        // routes/api.php n'est pas enregistré dans bootstrap/app.php :
        // la surface API est absente (404), même avec un jeton Sanctum.
        $user = $this->createCandidate(['email' => 'api.'.uniqid().'@example.test'], false);
        $token = $user->createToken('lot-a')->plainTextToken;

        $this->getJson('/api/user')->assertNotFound();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/user')->assertNotFound();
        $this->getJson('/api/diplomes')->assertNotFound();

        // Et si un JSON utilisateur est produit ailleurs, les champs
        // sensibles restent masqués par le modèle.
        $serialized = $user->fresh()->toArray();
        $this->assertArrayNotHasKey('password', $serialized);
        $this->assertArrayNotHasKey('remember_token', $serialized);
        $this->assertArrayNotHasKey('two_factor_secret', $serialized);
    }

    // ------------------------------------------------------------------
    // Point 4 — Modifier le prix côté client
    // ------------------------------------------------------------------

    public function test_p4_checkout_ignores_client_supplied_price_amount_and_plan(): void
    {
        $enterprise = $this->createEnterprise(['email' => 'ent-prix.'.uniqid().'@example.test'], [], false);
        $subscription = $this->pendingSubscription($enterprise, 399);
        $cheapPlan = Abonnement::create([
            'nom' => 'GratuitLotA', 'description' => 'x', 'montant' => 0, 'duree' => 365, 'actif' => true,
        ]);

        $this->actingAs($enterprise)->postJson("/paiement/checkout/{$subscription->id}", [
            'acceptation_conditions' => 1,
            'montant' => 0.01,
            'prix' => 0.01,
            'price' => 1,
            'amount' => 1,
            'amount_total' => 100,
            'unit_amount' => 100,
            'plan_id' => $cheapPlan->id,
            'abonnement_id' => $cheapPlan->id,
            'quantity' => 1,
        ])->assertOk()->assertJsonPath('success', true);

        // La passerelle reçoit la souscription serveur : forfait à 399 $,
        // aucun prix client ne transite, statut toujours en attente.
        $this->assertSame(1, $this->gateway->checkoutCalls);
        $this->assertSame(399.0, $this->gateway->capturedPlanAmount);
        $this->assertSame('En attente', $subscription->fresh()->status);
        $this->assertSame(399.0, (float) $subscription->fresh()->abonnement->montant);
    }

    public function test_p4_enterprise_subscription_ignores_client_price_and_status(): void
    {
        $enterprise = $this->createEnterprise(['email' => 'ent-souscrire.'.uniqid().'@example.test'], [], false);
        $plan = Abonnement::firstOrCreate(
            ['nom' => 'Entreprise'],
            ['description' => 'Forfait lot A.', 'montant' => 399, 'duree' => 365, 'actif' => true]
        );

        $this->actingAs($enterprise)->post('/entreprise/abonnements/souscrire', [
            'abonnement_id' => $plan->id,
            'montant' => 0,
            'prix' => 0,
            'price' => 0,
            'status' => 'Actif',
            'date_fin' => now()->addYears(10)->toDateString(),
        ]);

        $created = UserAbonnement::where('user_id', $enterprise->id)->latest('id')->first();
        $this->assertNotNull($created);
        // Payant = « En attente » malgré status/montant falsifiés côté client.
        $this->assertSame('En attente', $created->status);
        $this->assertSame(399.0, (float) $created->abonnement->montant);
        $this->assertTrue($created->date_fin->lt(now()->addYears(2)));
    }

    public function test_p4_candidate_cannot_subscribe_to_paid_enterprise_plan_by_id(): void
    {
        $candidate = $this->createCandidate(['email' => 'cand-plan.'.uniqid().'@example.test'], false);
        $paidPlan = Abonnement::firstOrCreate(
            ['nom' => 'Entreprise'],
            ['description' => 'Forfait lot A.', 'montant' => 399, 'duree' => 365, 'actif' => true]
        );

        $this->actingAs($candidate)->postJson('/user/plan-souscrire', [
            'abonnement_id' => $paidPlan->id,
            'montant' => 0,
            'status' => 'Actif',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->assertDatabaseMissing('user_abonnements', [
            'user_id' => $candidate->id,
            'abonnement_id' => $paidPlan->id,
        ]);
    }

    public function test_p4_webhook_with_tampered_amount_does_not_activate(): void
    {
        $enterprise = $this->createEnterprise(['email' => 'ent-webhook.'.uniqid().'@example.test'], [], false);
        $subscription = $this->pendingSubscription($enterprise, 399);
        $subscription->forceFill(['stripe_checkout_session_id' => 'cs_lot_a'])->save();

        // Événement « payé » mais 1,00 $ au lieu de 399,00 $.
        $this->gateway->nextEvent['user_abonnement_id'] = $subscription->id;
        $this->gateway->nextEvent['amount_total'] = 100;

        $this->postJson('/stripe/webhook', [])->assertOk();
        $this->assertSame('En attente', $subscription->fresh()->status);
    }

    // ------------------------------------------------------------------
    // Point 5 — Commander -1 article (négatif / zéro)
    // ------------------------------------------------------------------

    public function test_p5_no_cart_quantity_or_boost_routes_exist(): void
    {
        // Preuve d'absence : aucun panier / quantité / boost dans les routes.
        $uris = collect(Route::getRoutes())->map(fn ($r) => $r->uri())->all();
        foreach ($uris as $uri) {
            $this->assertDoesNotMatchRegularExpression(
                '#(panier|cart|boost|quantite|quantity)#i',
                $uri,
                "Route inattendue de type panier/quantité : {$uri}"
            );
        }
        $this->assertNotEmpty($uris);
    }

    public function test_p5_negative_or_zero_plan_ids_are_rejected(): void
    {
        $candidate = $this->createCandidate(['email' => 'cand-neg.'.uniqid().'@example.test'], false);
        $enterprise = $this->createEnterprise(['email' => 'ent-neg.'.uniqid().'@example.test'], [], false);

        foreach ([-1, 0] as $badId) {
            $this->actingAs($candidate)->postJson('/user/plan-souscrire', ['abonnement_id' => $badId])
                ->assertStatus(422);
            $this->actingAs($enterprise)->post('/entreprise/abonnements/souscrire', ['abonnement_id' => $badId])
                ->assertNotFound();
        }

        $this->assertDatabaseMissing('user_abonnements', ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing('user_abonnements', ['user_id' => $enterprise->id]);
    }

    public function test_p5_negative_quantity_or_amount_at_checkout_changes_nothing(): void
    {
        $enterprise = $this->createEnterprise(['email' => 'ent-qte.'.uniqid().'@example.test'], [], false);
        $subscription = $this->pendingSubscription($enterprise, 399);

        foreach ([-1, 0] as $quantity) {
            $this->actingAs($enterprise)->postJson("/paiement/checkout/{$subscription->id}", [
                'acceptation_conditions' => 1,
                'quantity' => $quantity,
                'quantite' => $quantity,
                'montant' => -399,
                'amount_total' => -39900,
            ])->assertOk();
        }

        // Quantité figée à 1 côté serveur (StripeGateway) : le montant vu
        // par la passerelle reste le forfait plein, jamais négatif.
        $this->assertSame(399.0, $this->gateway->capturedPlanAmount);
        $this->assertSame('En attente', $subscription->fresh()->status);
        $this->assertSame(1, UserAbonnement::where('user_id', $enterprise->id)->count());
    }

    public function test_p5_admin_cannot_create_plan_with_negative_amount_or_duration(): void
    {
        $admin = $this->createUserWithRole('admin');

        $this->actingAs($admin)->post('/admin/abonnements', [
            'nom' => 'PlanNegatifLotA',
            'description' => 'Attaque quantité négative',
            'montant' => -100,
            'duree' => -30,
            'actif' => 1,
            'fonctionnalites' => ['x'],
        ])->assertSessionHasErrors(['montant', 'duree']);

        $this->assertDatabaseMissing('abonnements', ['nom' => 'PlanNegatifLotA']);
    }

    public function test_p5_negative_per_page_does_not_crash_or_leak(): void
    {
        [$owner, $offer] = $this->victimScenario();

        foreach ([-1, 0, -100] as $perPage) {
            $status = $this->actingAs($owner)
                ->get("/entreprise/offres/{$offer->id}/candidatures?per_page={$perPage}")
                ->getStatusCode();
            $this->assertNotSame(500, $status, "per_page={$perPage} a provoqué un 500");
        }
    }

    public function test_p5_negative_salary_on_own_offer_update_is_rejected(): void
    {
        [$owner, $offer] = $this->victimScenario();

        $payload = $this->validOfferPayload(['salary_min' => -5000, 'salary_max' => -1000]);
        $this->actingAs($owner)->putJson("/entreprise/offres/update/{$offer->id}", $payload)
            ->assertStatus(422);

        $this->assertSame(70000, (int) $offer->fresh()->salaire_min);
    }
}

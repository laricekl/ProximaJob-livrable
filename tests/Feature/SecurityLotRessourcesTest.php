<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\Ressource;
use App\Models\User;
use App\Models\UserAbonnement;
use App\Services\Payments\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;
use ZipArchive;

/**
 * Fausse passerelle : rejoue le contrat de StripeGateway (signature déjà
 * vérifiée, événement normalisé sans les détails de session) pour tester
 * le contrôle du corps signé par le contrôleur. Aucun appel réseau.
 */
class SecurityLotFakeGateway implements PaymentGateway
{
    public array $nextEvent = [
        'type' => 'checkout.session.completed',
        'session_id' => 'cs_test_lot',
        'payment_intent' => 'pi_test_lot',
        'user_abonnement_id' => null,
    ];

    public function createCheckoutSession(UserAbonnement $subscription): array
    {
        return ['id' => 'cs_test_lot', 'url' => 'https://checkout.stripe.test/pay/cs_test_lot'];
    }

    public function parseWebhookEvent(string $payload, string $signature): array
    {
        return $this->nextEvent;
    }
}

/**
 * Régressions du lot sécurité G7–G10 (audit du 18 déc. 2026).
 */
class SecurityLotRessourcesTest extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    // ---------------------------------------------------------------- G7

    private function createResources(): void
    {
        Ressource::create([
            'titre' => 'Guide gratuit public',
            'type' => 'document',
            'fichier_url' => 'https://example.test/guide-gratuit.pdf',
            'description' => 'Visible par tous.',
            'access' => 'gratuit',
        ]);
        Ressource::create([
            'titre' => 'Guide premium secret',
            'type' => 'document',
            'fichier_url' => 'https://example.test/guide-premium-secret.pdf',
            'description' => 'Réservé au forfait Pro.',
            'access' => 'premium',
        ]);
        Ressource::create([
            'titre' => 'Guide entreprise secret',
            'type' => 'document',
            'fichier_url' => 'https://example.test/guide-entreprise-secret.pdf',
            'description' => 'Réservé aux entreprises.',
            'access' => 'entreprise',
        ]);
    }

    public function test_g7_public_page_only_shows_free_resources_and_links(): void
    {
        $this->createResources();

        $this->get(route('ressources'))
            ->assertOk()
            ->assertSee('Guide gratuit public')
            ->assertSee('https://example.test/guide-gratuit.pdf', false)
            ->assertDontSee('Guide premium secret')
            ->assertDontSee('guide-premium-secret.pdf', false)
            ->assertDontSee('Guide entreprise secret')
            ->assertDontSee('guide-entreprise-secret.pdf', false);
    }

    public function test_g7_candidate_without_plan_does_not_see_premium(): void
    {
        $this->createResources();
        $candidate = $this->createCandidate([], false);

        $this->actingAs($candidate)->get(route('ressources'))
            ->assertOk()
            ->assertSee('Guide gratuit public')
            ->assertDontSee('Guide premium secret')
            ->assertDontSee('guide-premium-secret.pdf', false)
            ->assertDontSee('Guide entreprise secret');
    }

    public function test_g7_pro_candidate_sees_premium_but_not_entreprise(): void
    {
        $this->createResources();
        $candidate = $this->createCandidate([], true); // forfait Pro actif

        $this->actingAs($candidate)->get(route('ressources'))
            ->assertOk()
            ->assertSee('Guide premium secret')
            ->assertSee('https://example.test/guide-premium-secret.pdf', false)
            ->assertDontSee('Guide entreprise secret')
            ->assertDontSee('guide-entreprise-secret.pdf', false);
    }

    public function test_g7_entreprise_sees_entreprise_resources(): void
    {
        $this->createResources();
        $enterprise = $this->createEnterprise();

        $this->actingAs($enterprise)->get(route('ressources'))
            ->assertOk()
            ->assertSee('Guide entreprise secret')
            ->assertSee('https://example.test/guide-entreprise-secret.pdf', false)
            ->assertDontSee('Guide premium secret');
    }

    // ---------------------------------------------------------------- G8

    private function docxFor(User $user, array $entries, int $bombBytes = 0): void
    {
        Storage::fake('private');
        $path = Storage::disk('private')->path('cvs-source/cv-test.docx');
        @mkdir(dirname($path), 0777, true);

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        if ($bombBytes > 0) {
            // Écrit en flux pour ne pas charger la bombe en mémoire.
            $bombPath = $path.'.bombe';
            $handle = fopen($bombPath, 'wb');
            $chunk = str_repeat('A', 1024 * 1024);
            for ($written = 0; $written < $bombBytes; $written += strlen($chunk)) {
                fwrite($handle, $chunk);
            }
            fclose($handle);
            $zip->addFile($bombPath, 'word/media/bombe.bin');
            $zip->setCompressionName('word/media/bombe.bin', ZipArchive::CM_DEFLATE);
        }
        $zip->close();
        @unlink($path.'.bombe');

        $user->forceFill(['cv' => 'cvs-source/cv-test.docx'])->save();
    }

    public function test_g8_docx_zip_bomb_is_rejected_cleanly(): void
    {
        $candidate = $this->createCandidate([], false);
        // ~51 Mo décompressés dans une archive minuscule (zip-bomb).
        $this->docxFor($candidate, [
            'word/document.xml' => '<w:document><w:t>CV</w:t></w:document>',
        ], bombBytes: 51 * 1024 * 1024);

        $this->actingAs($candidate)
            ->postJson(route('cv.import-uploaded'))
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_g8_docx_with_too_many_entries_is_rejected(): void
    {
        $candidate = $this->createCandidate([], false);
        $entries = ['word/document.xml' => '<w:document><w:t>CV</w:t></w:document>'];
        for ($i = 0; $i < 1001; $i++) {
            $entries["word/extra-{$i}.xml"] = '<x/>';
        }
        $this->docxFor($candidate, $entries);

        $this->actingAs($candidate)
            ->postJson(route('cv.import-uploaded'))
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_g8_legitimate_docx_still_imports(): void
    {
        config([
            'prism.providers.deepseek.api_key' => null,
            'prism.providers.gemini.api_key' => null,
        ]);
        $candidate = $this->createCandidate([], false);
        $this->docxFor($candidate, [
            'word/document.xml' => '<w:document><w:t>Camille Martin camille@example.test</w:t></w:document>',
        ]);

        $this->actingAs($candidate)
            ->postJson(route('cv.import-uploaded'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('fields.email_cv', 'camille@example.test');
    }

    // ---------------------------------------------------------------- G9

    private SecurityLotFakeGateway $gateway;

    private function pendingSubscriptionWithSession(User $user): UserAbonnement
    {
        $plan = Abonnement::create([
            'nom' => 'Plan lot '.uniqid(),
            'duree' => 30,
            'montant' => 49,
            'description' => 'Plan de test.',
            'actif' => true,
        ]);

        // unguarded : date_fin/status/stripe_* ne sont plus mass-assignables (G12).
        return UserAbonnement::unguarded(fn () => UserAbonnement::create([
            'user_id' => $user->id,
            'abonnement_id' => $plan->id,
            'date_debut' => now(),
            'date_fin' => now()->addDays(30),
            'status' => 'En attente',
            'stripe_checkout_session_id' => 'cs_test_lot',
        ]));
    }

    private function postStripeWebhook(UserAbonnement $subscription, array $sessionOverrides = [])
    {
        config(['stripe.webhook_secret' => 'whsec_fake', 'stripe.currency' => 'cad']);
        $this->gateway = new SecurityLotFakeGateway;
        $this->gateway->nextEvent['user_abonnement_id'] = $subscription->id;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $session = array_merge([
            'id' => 'cs_test_lot',
            'payment_status' => 'paid',
            'amount_total' => 4900,
            'currency' => 'cad',
            'payment_intent' => 'pi_test_lot',
            'metadata' => ['user_abonnement_id' => (string) $subscription->id],
        ], $sessionOverrides);

        return $this->call(
            'POST',
            route('stripe.webhook'),
            [],
            [],
            [],
            ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=fake', 'CONTENT_TYPE' => 'application/json'],
            json_encode([
                'type' => 'checkout.session.completed',
                'data' => ['object' => $session],
            ])
        );
    }

    public function test_g9_coherent_paid_webhook_activates(): void
    {
        $subscription = $this->pendingSubscriptionWithSession($this->createCandidate([], false));

        $this->postStripeWebhook($subscription)->assertOk();

        $this->assertSame('Actif', $subscription->fresh()->status);
    }

    public function test_g9_unpaid_session_does_not_activate(): void
    {
        $subscription = $this->pendingSubscriptionWithSession($this->createCandidate([], false));

        $this->postStripeWebhook($subscription, ['payment_status' => 'unpaid'])->assertOk();

        $this->assertSame('En attente', $subscription->fresh()->status);
    }

    public function test_g9_wrong_amount_does_not_activate(): void
    {
        $subscription = $this->pendingSubscriptionWithSession($this->createCandidate([], false));

        $this->postStripeWebhook($subscription, ['amount_total' => 100])->assertOk();

        $this->assertSame('En attente', $subscription->fresh()->status);
    }

    public function test_g9_wrong_currency_does_not_activate(): void
    {
        $subscription = $this->pendingSubscriptionWithSession($this->createCandidate([], false));

        $this->postStripeWebhook($subscription, ['currency' => 'usd'])->assertOk();

        $this->assertSame('En attente', $subscription->fresh()->status);
    }

    public function test_g9_other_session_does_not_activate(): void
    {
        $subscription = $this->pendingSubscriptionWithSession($this->createCandidate([], false));
        // La passerelle rapporte une session différente de celle créée
        // pour cette souscription.
        config(['stripe.webhook_secret' => 'whsec_fake', 'stripe.currency' => 'cad']);
        $gateway = new SecurityLotFakeGateway;
        $gateway->nextEvent['session_id'] = 'cs_autre_session';
        $gateway->nextEvent['user_abonnement_id'] = $subscription->id;
        $this->app->instance(PaymentGateway::class, $gateway);

        $this->call(
            'POST',
            route('stripe.webhook'),
            [],
            [],
            [],
            ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=fake', 'CONTENT_TYPE' => 'application/json'],
            json_encode([
                'type' => 'checkout.session.completed',
                'data' => ['object' => [
                    'id' => 'cs_autre_session',
                    'payment_status' => 'paid',
                    'amount_total' => 4900,
                    'currency' => 'cad',
                ]],
            ])
        )->assertOk();

        $this->assertSame('En attente', $subscription->fresh()->status);
    }

    // --------------------------------------------------------------- G10
    // Le détail d'offre passe par UserController::jobdetails (autre
    // agent) : ce test échoue tant que le correctif proposé au
    // coordinateur n'y est pas appliqué, et passe ensuite.

    public function test_g10_non_active_offer_is_404_for_the_public(): void
    {
        foreach (['brouillon', 'desactive', 'expire'] as $status) {
            $offer = $this->createOfferFor(null, ['status' => $status]);

            $this->get(route('job_infos', $offer))->assertNotFound();
        }
    }

    public function test_g10_expired_active_offer_is_404_for_the_public(): void
    {
        $offer = $this->createOfferFor(null, [
            'status' => 'active',
            'date_fin' => now()->subDay()->toDateString(),
        ]);

        $this->get(route('job_infos', $offer))->assertNotFound();
    }

    public function test_g10_active_offer_stays_public(): void
    {
        $offer = $this->createOfferFor(null, ['status' => 'active']);

        $this->get(route('job_infos', $offer))->assertOk();
    }
}

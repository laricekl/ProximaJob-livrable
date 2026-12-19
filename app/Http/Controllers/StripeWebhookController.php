<?php

namespace App\Http\Controllers;

use App\Models\UserAbonnement;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\SubscriptionActivationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;

/**
 * Réception des webhooks Stripe.
 *
 * Seul canal d'activation automatique : la signature est vérifiée par la
 * passerelle avant tout traitement. Répondre 200 même quand la
 * souscription est introuvable évite que Stripe ne réessaie en boucle
 * pour un événement qui ne nous concerne pas ; le cas est journalisé.
 *
 * Avant activation, l'événement signé est en plus confronté à la
 * souscription attendue : session Checkout correspondante, paiement
 * effectivement encaissé (payment_status = paid), montant et devise
 * égaux au forfait. Tout écart (ou champ absent) refuse l'activation,
 * journalisé, sans faire réessayer Stripe (200) : un montant faux ne
 * se corrigera pas tout seul au renvoi.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentGateway $gateway, SubscriptionActivationService $activator)
    {
        if (! config('stripe.webhook_secret')) {
            Log::warning('Webhook Stripe reçu alors qu\'aucun secret de webhook n\'est configuré.');

            return response()->json(['error' => 'Webhook non configuré.'], 503);
        }

        try {
            $event = $gateway->parseWebhookEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature', '')
            );
        } catch (SignatureVerificationException) {
            return response()->json(['error' => 'Signature invalide.'], 400);
        } catch (\UnexpectedValueException) {
            return response()->json(['error' => 'Payload illisible.'], 400);
        }

        if ($event['type'] === 'checkout.session.completed') {
            $event = $this->withSessionDetails($event, $request->getContent());
            $subscription = $this->findSubscription($event);

            if (! $subscription) {
                Log::warning('Webhook Stripe : souscription introuvable pour la session complétée.', [
                    'session_id' => $event['session_id'] ?? null,
                    'user_abonnement_id' => $event['user_abonnement_id'] ?? null,
                ]);
            } elseif (($reason = $this->mismatchReason($event, $subscription)) !== null) {
                Log::warning('Webhook Stripe : activation refusée, événement incohérent avec la souscription.', [
                    'reason' => $reason,
                    'user_abonnement_id' => $subscription->id,
                    'session_id' => $event['session_id'] ?? null,
                    'payment_status' => $event['payment_status'] ?? null,
                    'amount_total' => $event['amount_total'] ?? null,
                    'currency' => $event['currency'] ?? null,
                ]);
            } else {
                $activator->activate($subscription, $event['payment_intent']);
            }
        }

        return response()->json(['received' => true]);
    }

    /**
     * Complète l'événement normalisé avec les champs de la session
     * présents dans le corps signé (déjà authentifié par la passerelle),
     * quand la passerelle ne les expose pas elle-même.
     */
    private function withSessionDetails(array $event, string $payload): array
    {
        $object = json_decode($payload, true)['data']['object'] ?? [];

        if (! is_array($object)) {
            return $event;
        }

        foreach (['payment_status', 'amount_total', 'currency'] as $field) {
            $event[$field] ??= $object[$field] ?? null;
        }

        return $event;
    }

    /**
     * Raison du refus d'activation, ou null si l'événement correspond
     * exactement à la souscription attendue.
     */
    private function mismatchReason(array $event, UserAbonnement $subscription): ?string
    {
        // Correspondance de session : l'événement doit viser la session
        // Checkout créée pour cette souscription, pas une autre.
        if (empty($event['session_id'])
            || ! $subscription->stripe_checkout_session_id
            || ! hash_equals($subscription->stripe_checkout_session_id, (string) $event['session_id'])) {
            return 'session_mismatch';
        }

        if (! empty($event['user_abonnement_id'])
            && (int) $event['user_abonnement_id'] !== $subscription->id) {
            return 'subscription_mismatch';
        }

        // checkout.session.completed peut arriver avant l'encaissement
        // (moyens de paiement différés) : seul « paid » active.
        if (($event['payment_status'] ?? null) !== 'paid') {
            return 'payment_not_paid';
        }

        $plan = $subscription->abonnement;
        if (! $plan) {
            return 'plan_missing';
        }

        $expectedAmount = (int) round((float) $plan->montant * 100);
        if (! isset($event['amount_total']) || (int) $event['amount_total'] !== $expectedAmount) {
            return 'amount_mismatch';
        }

        $expectedCurrency = strtolower((string) config('stripe.currency', 'cad'));
        if (strtolower((string) ($event['currency'] ?? '')) !== $expectedCurrency) {
            return 'currency_mismatch';
        }

        return null;
    }

    private function findSubscription(array $event): ?UserAbonnement
    {
        if (! empty($event['user_abonnement_id'])) {
            return UserAbonnement::find($event['user_abonnement_id']);
        }

        if (! empty($event['session_id'])) {
            return UserAbonnement::where('stripe_checkout_session_id', $event['session_id'])->first();
        }

        return null;
    }
}

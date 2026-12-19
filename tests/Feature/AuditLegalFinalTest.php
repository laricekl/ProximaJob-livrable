<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\UserAbonnement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;

/**
 * Audit légal/Loi 25 (18 déc. 2026) — preuves d'exécution finales :
 * pages légales rendues FR/EN, acceptation des conditions de vente
 * exigée avant paiement, candidats gratuits sans gate Pro.
 */
class AuditLegalFinalTest extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    public function test_pages_legales_rendues_en_francais_et_anglais(): void
    {
        foreach (['/policy', '/terms', '/cookies', '/remboursement'] as $url) {
            $this->get($url)->assertOk();
            $this->get($url.'?locale=en')->assertOk();
        }

        $this->get('/terms')->assertSee('399', false);
        $this->get('/remboursement')->assertSee('remboursement', false);
    }

    public function test_paiement_refuse_sans_acceptation_des_conditions_de_vente(): void
    {
        $user = $this->createEnterprise();
        $plan = Abonnement::create([
            'nom' => 'Entreprise test',
            'duree' => 365,
            'montant' => 399,
            'description' => 'Plan de test.',
            'actif' => true,
        ]);
        $subscription = UserAbonnement::unguarded(fn () => UserAbonnement::create([
            'user_id' => $user->id,
            'abonnement_id' => $plan->id,
            'date_debut' => now(),
            'date_fin' => now()->addDays(365),
            'status' => 'En attente',
        ]));

        $this->actingAs($user)
            ->postJson(route('paiement.checkout', $subscription))
            ->assertStatus(422)
            ->assertJsonValidationErrors('acceptation_conditions');
    }

    public function test_candidat_gratuit_accede_a_la_personnalisation_cv_sans_forfait_pro(): void
    {
        $candidate = $this->createCandidate([], false);

        // Sans profil CV : redirection vers infos-cv, pas vers un forfait payant.
        $this->actingAs($candidate)
            ->get(route('cv.personalization.form'))
            ->assertRedirect(route('infos.cv'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Entreprise;
use App\Models\Postulation;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Models\UserAbonnement;
use App\Support\LikeSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Lot sécurité G12/G16 + cosmétiques : mass assignment des champs
 * sensibles, jokers LIKE, in_array strict, commandes de test en prod.
 */
class SecurityLotModelesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_sensitive_fields_are_not_mass_assignable(): void
    {
        $user = new User;
        $user->fill([
            'name' => 'Test',
            'status' => 'Actif',
            'is_active' => true,
            'email_verified_at' => now(),
            'two_factor_secret' => 'secret',
            'two_factor_recovery_codes' => 'codes',
            'provider' => 'google',
            'provider_id' => '123',
            'password_changed_at' => now(),
            'last_login_at' => now(),
        ]);

        $this->assertSame('Test', $user->name);
        foreach (['status', 'is_active', 'email_verified_at', 'two_factor_secret',
            'two_factor_recovery_codes', 'provider', 'provider_id',
            'password_changed_at', 'last_login_at'] as $field) {
            $this->assertNull($user->getAttribute($field), "{$field} ne doit pas être mass-assignable");
        }
    }

    public function test_entreprise_postulation_abonnement_sensitive_fields_are_not_mass_assignable(): void
    {
        $entreprise = new Entreprise;
        $entreprise->fill(['company_name' => 'ACME', 'status' => 'approved',
            'verified_at' => now(), 'is_featured' => true, 'rejection_reason' => 'x']);
        $this->assertSame('ACME', $entreprise->company_name);
        foreach (['status', 'verified_at', 'is_featured', 'rejection_reason'] as $field) {
            $this->assertNull($entreprise->getAttribute($field), "Entreprise.{$field}");
        }

        $postulation = new Postulation;
        $postulation->fill(['cv' => 'cv.pdf', 'status' => 'accepted', 'match_score' => 100,
            'admin_notes' => 'note', 'autopostulation' => true,
            'application_date' => now(), 'algorithm_version' => '9', 'match_details' => []]);
        $this->assertSame('cv.pdf', $postulation->cv);
        foreach (['status', 'match_score', 'admin_notes', 'autopostulation',
            'application_date', 'algorithm_version', 'match_details'] as $field) {
            $this->assertNull($postulation->getAttribute($field), "Postulation.{$field}");
        }

        $abonnement = new UserAbonnement;
        $abonnement->fill(['date_debut' => now(), 'date_fin' => now()->addYear(),
            'status' => 'Actif', 'stripe_checkout_session_id' => 'cs_x',
            'stripe_payment_intent_id' => 'pi_x']);
        foreach (['date_fin', 'status', 'stripe_checkout_session_id', 'stripe_payment_intent_id'] as $field) {
            $this->assertNull($abonnement->getAttribute($field), "UserAbonnement.{$field}");
        }
    }

    public function test_force_fill_still_sets_sensitive_fields_for_trusted_code(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['status' => 'Suspendu', 'is_active' => false])->save();

        $this->assertSame('Suspendu', $user->fresh()->status);
        $this->assertFalse((bool) $user->fresh()->is_active);
    }

    public function test_like_wildcards_are_escaped(): void
    {
        $this->assertSame('100\\%\\_\\\\', LikeSearch::escape('100%_\\'));
        $this->assertSame('%a\\%b%', LikeSearch::contains('a%b'));

        DB::table('categories')->insert([
            ['nom' => '100%_reel'],
            ['nom' => '100X reell'],
        ]);

        // SQLite (tests) exige la clause ESCAPE explicite ; PostgreSQL
        // (production) et MySQL utilisent l'antislash par défaut.
        $found = DB::table('categories')
            ->whereRaw("nom like ? escape '\\'", [LikeSearch::contains('100%_')])
            ->pluck('nom');

        $this->assertSame(['100%_reel'], $found->all());
    }

    public function test_ip_allowlist_uses_strict_comparison(): void
    {
        $settings = new SecuritySetting(['admin_ips' => ['10.0.0.1']]);

        $this->assertTrue($settings->isIpAllowed('10.0.0.1'));
        $this->assertFalse($settings->isIpAllowed('10.0.0.2'));
        // Comparaison lâche : true == '10.0.0.1' vaudrait vrai.
        $this->assertFalse($settings->isIpAllowed(true));
    }

    public function test_test_commands_are_refused_in_production(): void
    {
        $original = $this->app['env'];
        $this->app->instance('env', 'production');

        try {
            $this->artisan('email:test', ['email' => 'personne@example.com'])
                ->assertExitCode(1);
            $this->artisan('gemini:test')->assertExitCode(1);
            $this->artisan('gemini:test-cv', ['candidateId' => 1, 'offerId' => 1])
                ->assertExitCode(1);
        } finally {
            $this->app->instance('env', $original);
        }
    }

    public function test_health_endpoint_hides_checks_from_public(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJsonStructure(['status', 'timestamp'])
            ->assertJsonMissingPath('checks');
    }
}

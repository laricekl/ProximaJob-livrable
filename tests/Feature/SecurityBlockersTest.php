<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;

/**
 * Régressions des bloquants de l'audit de sécurité du 18 décembre 2026.
 */
class SecurityBlockersTest extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    // ---- B1 : porte latérale appli.login ----

    public function test_appli_login_route_no_longer_exists(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin-b1@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('admin-pass'),
            'status' => 'Actif',
        ]);
        $admin->syncRoles(['admin']);

        $this->post('/appli.login', [
            'email' => 'admin-b1@example.com',
            'password' => 'admin-pass',
        ])->assertNotFound();

        $this->assertGuest();
    }

    public function test_admin_cannot_login_through_candidate_form(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin-b1b@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('admin-pass'),
            'status' => 'Actif',
        ]);
        $admin->syncRoles(['admin']);

        $this->post('/login', [
            'email' => 'admin-b1b@example.com',
            'password' => 'admin-pass',
        ]);

        $this->assertGuest();
    }

    // ---- B2 : OAuth ----

    private function mockSocialiteUser(string $provider, array $claims): void
    {
        config([
            "services.{$provider}.client_id" => 'configured',
            "services.{$provider}.client_secret" => 'configured',
            "services.{$provider}.redirect" => "http://localhost/auth/{$provider}/callback",
        ]);

        $socialUser = new class($claims)
        {
            public array $user;

            public function __construct(private array $claims)
            {
                $this->user = $claims['raw'] ?? [];
            }

            public function getId()
            {
                return $this->claims['id'];
            }

            public function getEmail()
            {
                return $this->claims['email'];
            }

            public function getName()
            {
                return $this->claims['name'] ?? 'Social User';
            }

            public function getAvatar()
            {
                return null;
            }
        };

        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($socialUser);
        Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);
    }

    public function test_oauth_cannot_take_over_admin_account_by_email(): void
    {
        $admin = User::factory()->create([
            'email' => 'victime-admin@example.com',
            'email_verified_at' => now(),
            'status' => 'Actif',
        ]);
        $admin->syncRoles(['admin']);

        $this->mockSocialiteUser('google', [
            'id' => 'google-attacker-1',
            'email' => 'victime-admin@example.com',
            'raw' => ['email_verified' => true],
        ]);

        $this->withSession(['oauth_mode' => 'login'])
            ->get('/auth/google/callback')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNull($admin->fresh()->provider_id);
    }

    public function test_oauth_cannot_link_existing_account_without_verified_email_claim(): void
    {
        $candidate = $this->createCandidate(['email' => 'victime-candidat@example.com'], false);

        // Facebook ne transmet pas de claim email_verified.
        $this->mockSocialiteUser('facebook', [
            'id' => 'fb-attacker-1',
            'email' => 'victime-candidat@example.com',
            'raw' => [],
        ]);

        $this->withSession(['oauth_mode' => 'login'])
            ->get('/auth/facebook/callback')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNull($candidate->fresh()->provider_id);
    }

    public function test_oauth_login_works_for_linked_candidate(): void
    {
        $candidate = $this->createCandidate([
            'email' => 'lie@example.com',
            'provider' => 'google',
            'provider_id' => 'google-123',
        ], false);

        $this->mockSocialiteUser('google', [
            'id' => 'google-123',
            'email' => 'lie@example.com',
            'raw' => ['email_verified' => true],
        ]);

        $this->withSession(['oauth_mode' => 'login'])
            ->get('/auth/google/callback');

        $this->assertAuthenticatedAs($candidate);
    }

    public function test_oauth_registration_uses_strong_random_password(): void
    {
        $this->mockSocialiteUser('google', [
            'id' => 'google-new-1',
            'email' => 'nouveau-social@example.com',
            'raw' => ['email_verified' => true],
        ]);

        // Acceptations recueillies avant la redirection OAuth (âge +
        // conditions), conservées en session jusqu'au callback.
        $this->withSession([
            'oauth_mode' => 'register',
            'oauth_role' => 'candidat',
            'oauth_terms_accepted_at' => now()->toDateTimeString(),
            'oauth_terms_version' => config('consentements.terms_version'),
            'oauth_age_attested_at' => now()->toDateTimeString(),
        ])->get('/auth/google/callback');

        $user = User::where('email', 'nouveau-social@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        // Ni uniqid() ni un mot de passe trivial ne doivent ouvrir le compte.
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertGreaterThan(50, strlen($user->password));
    }

    // ---- B6 : seeders de démo ----

    public function test_demo_seeders_create_no_known_password_accounts_in_production(): void
    {
        // Le TestCase seed les rôles (et l'admin de démo) en environnement
        // de test : on repart d'une table vide pour prouver la garde.
        \Illuminate\Support\Facades\DB::table('model_has_roles')->delete();
        \Illuminate\Support\Facades\DB::table('users')->delete();
        config(['app.env' => 'production']);

        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'admin@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'contact@techsolutions.com']);
        // Les données de référence restent seedées en production.
        $this->assertDatabaseHas('categories', ['nom' => 'Informatique & Technologie']);
    }

    public function test_demo_seed_command_refuses_in_production(): void
    {
        config(['app.env' => 'production']);

        $this->artisan('demo:seed')->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    // ---- B3/B4 : téléversements et documents privés ----

    private function polyglotPdfNamedPhp(): \Illuminate\Http\UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($path, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");

        return new \Illuminate\Http\UploadedFile($path, 'cv.doc', 'application/pdf', null, true);
    }

    public function test_enterprise_logo_extension_comes_from_content_not_client_name(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        // Contenu PNG valide, nom client en .php : l'extension stockée doit
        // venir du contenu, jamais du client.
        $pngPath = tempnam(sys_get_temp_dir(), 'logo').'.png';
        imagepng(imagecreatetruecolor(40, 40), $pngPath);
        $logo = new \Illuminate\Http\UploadedFile($pngPath, 'shell.gif', 'image/png', null, true);

        $response = $this->post(route('register.entreprise'), [
            'name' => 'Martin',
            'prenom' => 'Claire',
            'email' => 'logo-polyglotte@example.com',
            'telephone' => '5145551234',
            'adresse' => '123 rue du Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'company_name' => 'Studio Polyglotte',
            'neq' => 'NEQ-99999',
            'age_attestation' => '1',
            'terms' => '1',
            'logo' => $logo,
        ]);

        $response->assertSessionHasNoErrors();
        $entreprise = \App\Models\Entreprise::where('company_name', 'Studio Polyglotte')->firstOrFail();
        $this->assertMatchesRegularExpression('/\.(jpg|png|gif)$/', (string) $entreprise->logo);
        $this->assertStringNotContainsString('.php', (string) $entreprise->logo);

        $stored = public_path($entreprise->logo);
        $this->assertFileExists($stored);
        @unlink($stored);
    }

    public function test_application_cv_is_stored_on_private_disk_only(): void
    {
        \Illuminate\Support\Facades\Storage::fake('private');
        $candidate = $this->createCandidate([], false);
        $offer = $this->createOfferFor();

        $this->actingAs($candidate)->post(route('candidatures.store'), [
            'offre_id' => $offer->id,
            'cv' => $this->polyglotPdfNamedPhp(),
        ])->assertSuccessful();

        $postulation = \App\Models\Postulation::where('user_id', $candidate->id)->firstOrFail();
        $this->assertStringEndsWith('.pdf', (string) $postulation->cv);
        \Illuminate\Support\Facades\Storage::disk('private')->assertExists($postulation->cv);
        $this->assertFileDoesNotExist(public_path($postulation->cv));
    }

    public function test_private_cv_preview_requires_ownership(): void
    {
        \Illuminate\Support\Facades\Storage::fake('private');
        $owner = $this->createCandidate([], false);
        $stranger = $this->createCandidate(['email' => 'etranger@example.com'], false);
        $offer = $this->createOfferFor();

        \Illuminate\Support\Facades\Storage::disk('private')->put('assets/cvs/test/cv.pdf', '%PDF-1.4 test');
        $postulation = \App\Models\Postulation::unguarded(fn () => \App\Models\Postulation::create([
            'user_id' => $owner->id,
            'offre_id' => $offer->id,
            'cv' => 'assets/cvs/test/cv.pdf',
            'status' => 'en_attente',
        ]));

        $this->actingAs($stranger)
            ->get(route('preview.cv-ia', $postulation->id))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('preview.cv-ia', $postulation->id))
            ->assertOk();
    }

    public function test_migration_command_moves_legacy_public_documents_to_private(): void
    {
        \Illuminate\Support\Facades\Storage::fake('private');
        $legacyDir = public_path('assets/cvs/legacy-test');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($legacyDir);
        file_put_contents($legacyDir.'/ancien-cv.pdf', '%PDF-1.4 legacy');

        try {
            $this->artisan('documents:migrer-prives')->assertSuccessful();

            \Illuminate\Support\Facades\Storage::disk('private')
                ->assertExists('assets/cvs/legacy-test/ancien-cv.pdf');
            $this->assertFileDoesNotExist($legacyDir.'/ancien-cv.pdf');
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($legacyDir);
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\AutresDoc;
use App\Models\CandidateSector;
use App\Models\CandidateSkill;
use App\Models\CvGenere;
use App\Models\CvProfile;
use App\Models\Notification;
use App\Models\Postulation;
use App\Models\Sector;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesTestAccounts;
use Tests\TestCase;
use ZipArchive;

/**
 * Lot 1 (Loi 25) : suppression exhaustive de compte, export ZIP complet
 * protégé par mot de passe, NEQ en lecture seule après validation,
 * attestation d'âge minimum à l'inscription.
 */
class AccountDeletionExportTest extends TestCase
{
    use CreatesTestAccounts;
    use RefreshDatabase;

    public function test_candidate_deletion_erases_everything_and_frees_email(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $candidate = $this->createCandidate(['email' => 'a-effacer@example.com']);
        $entrepriseUser = $this->createEnterprise(['email' => 'recruteur@example.com']);
        $offer = $this->createOfferFor($entrepriseUser);

        // Fichiers privés + photo publique.
        Storage::disk('private')->put('assets/cvs/cv-principal.pdf', 'CV-PRINCIPAL');
        Storage::disk('private')->put('assets/cvs/cv-candidature.pdf', 'CV-CANDIDATURE');
        Storage::disk('private')->put('cover-letters/lettre.pdf', 'LETTRE');
        Storage::disk('private')->put('documents/diplome.pdf', 'DIPLOME');
        Storage::disk('private')->put('personalized-cvs/cv-genere.pdf', 'CV-GENERE');
        Storage::disk('public')->put('assets/images/user_pdp/photo-candidat.jpg', 'PHOTO');

        $candidate->forceFill([
            'cv' => 'assets/cvs/cv-principal.pdf',
            'profile_photo_path' => 'photo-candidat.jpg',
        ])->save();

        $cvProfile = CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
        ]);
        CvGenere::create([
            'cv_profile_id' => $cvProfile->id,
            'nom_fichier' => 'cv-genere.pdf',
            'chemin_fichier' => 'personalized-cvs/cv-genere.pdf',
        ]);

        $postulation = Postulation::create([
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'cv' => 'assets/cvs/cv-candidature.pdf',
            'cover_letter' => 'cover-letters/lettre.pdf',
        ]);
        AutresDoc::create([
            'id_postulation' => $postulation->id,
            'intitule' => 'Diplôme',
            'path' => 'documents/diplome.pdf',
        ]);

        Notification::create([
            'user_id' => $candidate->id,
            'role' => 'candidat',
            'title' => 'Bienvenue',
            'message' => 'Message de test',
        ]);

        // Jeton Sanctum + session + rôle : tout doit disparaître.
        $candidate->createToken('test');
        DB::table('sessions')->insert([
            'id' => 'session-test-suppression',
            'user_id' => $candidate->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->actingAs($candidate)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $candidate->id]);
        $this->assertDatabaseMissing('cv_profiles', ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing('cv_generes', ['cv_profile_id' => $cvProfile->id]);
        $this->assertDatabaseMissing('postulations', ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing('autres_docs', ['id_postulation' => $postulation->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing('user_abonnements', ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $candidate->id]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $candidate->id]);

        Storage::disk('private')->assertMissing('assets/cvs/cv-principal.pdf');
        Storage::disk('private')->assertMissing('assets/cvs/cv-candidature.pdf');
        Storage::disk('private')->assertMissing('cover-letters/lettre.pdf');
        Storage::disk('private')->assertMissing('documents/diplome.pdf');
        Storage::disk('private')->assertMissing('personalized-cvs/cv-genere.pdf');
        Storage::disk('public')->assertMissing('assets/images/user_pdp/photo-candidat.jpg');

        // L'ancien courriel est réinscriptible.
        $this->post('/register', [
            'name' => 'Martin',
            'prenom' => 'Camille',
            'email' => 'a-effacer@example.com',
            'telephone' => '5145557777',
            'adresse' => '123 rue du Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'age_attestation' => '1',
            'terms' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'a-effacer@example.com']);
    }

    public function test_enterprise_deletion_removes_company_offers_and_public_page(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $entrepriseUser = $this->createEnterprise(['email' => 'entreprise-a-effacer@example.com']);
        $entreprise = $entrepriseUser->entreprise;
        $offer = $this->createOfferFor($entrepriseUser, ['titre' => 'Offre à effacer']);
        $slug = $offer->slug;

        Storage::disk('public')->put('entreprises/logos/logo-entreprise.png', 'LOGO');
        $entreprise->forceFill(['logo' => 'entreprises/logos/logo-entreprise.png'])->save();

        // La page publique de l'offre répond avant suppression.
        $this->get('/offres/'.$slug)->assertOk();

        // Le formulaire de suppression est présent dans le profil entreprise.
        $this->actingAs($entrepriseUser)
            ->get('/profile')
            ->assertOk()
            ->assertSee(route('profile.destroy'), false);

        $this->actingAs($entrepriseUser)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertDatabaseMissing('users', ['id' => $entrepriseUser->id]);
        $this->assertDatabaseMissing('entreprises', ['id' => $entreprise->id]);
        $this->assertDatabaseMissing('offres', ['id' => $offer->id]);
        $this->assertDatabaseMissing('user_abonnements', ['user_id' => $entrepriseUser->id]);
        Storage::disk('public')->assertMissing('entreprises/logos/logo-entreprise.png');

        $this->get('/offres/'.$slug)->assertNotFound();
    }

    public function test_admin_deletion_uses_same_exhaustive_treatment(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $admin = User::factory()->create(['email_verified_at' => now(), 'status' => 'Actif']);
        $admin->syncRoles(['admin']);
        $candidate = $this->createCandidate(['email' => 'supprime-par-admin@example.com']);

        Storage::disk('private')->put('assets/cvs/cv-admin.pdf', 'CV');
        $candidate->forceFill(['cv' => 'assets/cvs/cv-admin.pdf'])->save();
        CvProfile::create([
            'user_id' => $candidate->id,
            'nom' => 'Martin',
            'prenom' => 'Camille',
            'email' => $candidate->email,
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.users.delete', $candidate->id), ['password' => 'password'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('users', ['id' => $candidate->id]);
        $this->assertDatabaseMissing('cv_profiles', ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing('user_abonnements', ['user_id' => $candidate->id]);
        Storage::disk('private')->assertMissing('assets/cvs/cv-admin.pdf');
    }

    public function test_export_zip_contains_complete_json_and_private_files(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $candidate = $this->createCandidate(['email' => 'export-complet@example.com']);
        $candidate->forceFill(['salary_expectation_min' => 65000])->save();
        $entrepriseUser = $this->createEnterprise(['email' => 'export-recruteur@example.com']);
        $offer = $this->createOfferFor($entrepriseUser);

        Storage::disk('private')->put('assets/cvs/mon-cv.pdf', 'CONTENU-CV-EXACT');
        $candidate->forceFill(['cv' => 'assets/cvs/mon-cv.pdf'])->save();
        Postulation::create([
            'user_id' => $candidate->id,
            'offre_id' => $offer->id,
            'cv' => 'assets/cvs/mon-cv.pdf',
        ]);

        $sector = Sector::firstOrCreate(['name' => 'Santé'], ['slug' => 'sante', 'is_active' => true]);
        CandidateSector::create([
            'candidate_id' => $candidate->id,
            'sector_id' => $sector->id,
            'experience_years' => 4,
        ]);
        $skill = Skill::firstOrCreate(
            ['name' => 'Laravel'],
            ['slug' => 'laravel', 'category' => 'tech', 'is_active' => true]
        );
        CandidateSkill::create([
            'candidate_id' => $candidate->id,
            'skill_id' => $skill->id,
            'level' => 'avance',
            'years_experience' => 3,
        ]);

        // Refus sans mot de passe, puis avec un mauvais mot de passe.
        $this->actingAs($candidate)
            ->from('/profile')
            ->post(route('profile.export-donnees'), [])
            ->assertSessionHasErrorsIn('dataExport', 'password');
        $this->actingAs($candidate)
            ->from('/profile')
            ->post(route('profile.export-donnees'), ['password' => 'mauvais-mot-de-passe'])
            ->assertSessionHasErrorsIn('dataExport', 'password');

        $response = $this->actingAs($candidate)
            ->post(route('profile.export-donnees'), ['password' => 'password']);
        $response->assertOk();
        $response->assertHeader('content-type', 'application/zip');

        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());

        $json = json_decode((string) $zip->getFromName('mes-donnees-matchjuste.json'), true);
        $this->assertSame('export-complet@example.com', $json['compte']['email']);
        $this->assertEquals(65000, $json['compte']['salaire_minimum_souhaite']);
        $this->assertSame('Santé', $json['secteurs_candidat'][0]['secteur']);
        $this->assertSame('Laravel', $json['competences_candidat'][0]['competence']);
        $this->assertArrayNotHasKey('password', $json['compte']);

        // Le fichier privé est dans l'archive, contenu identique.
        $found = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_ends_with($zip->getNameIndex($i), 'mon-cv.pdf')) {
                $found = $zip->getFromIndex($i);
            }
        }
        $zip->close();
        $this->assertSame('CONTENU-CV-EXACT', $found);
    }

    public function test_neq_cannot_be_changed_after_enterprise_validation(): void
    {
        $entrepriseUser = $this->createEnterprise(
            ['email' => 'neq-verrouille@example.com'],
            ['neq' => '1234567890', 'verified_at' => now()]
        );

        $this->actingAs($entrepriseUser)
            ->from('/profile')
            ->patch(route('entreprise.settings.update'), [
                'company_name' => 'Entreprise QA',
                'neq' => '9999999999',
                'name' => 'Responsable',
                'email' => 'neq-verrouille@example.com',
            ])
            ->assertSessionHasErrors('neq');

        $this->assertSame('1234567890', $entrepriseUser->entreprise->fresh()->neq);

        // Le même NEQ (reformaté) reste accepté.
        $this->actingAs($entrepriseUser)
            ->patch(route('entreprise.settings.update'), [
                'company_name' => 'Entreprise QA',
                'neq' => '1234 567-890',
                'name' => 'Responsable',
                'email' => 'neq-verrouille@example.com',
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_registration_without_age_attestation_is_refused(): void
    {
        $this->from('/register')->post('/register', [
            'name' => 'Martin',
            'prenom' => 'Camille',
            'email' => 'sans-attestation@example.com',
            'telephone' => '5145558888',
            'adresse' => '123 rue du Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('age_attestation');
        $this->assertDatabaseMissing('users', ['email' => 'sans-attestation@example.com']);

        $this->from(route('entreprise.register'))->post(route('register.entreprise'), [
            'name' => 'Martin',
            'prenom' => 'Claire',
            'email' => 'entreprise-sans-attestation@example.com',
            'telephone' => '5145558889',
            'adresse' => '123 rue du Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'company_name' => 'Studio Sans Attestation',
            'neq' => '5555555555',
        ])->assertSessionHasErrors('age_attestation');
        $this->assertDatabaseMissing('users', ['email' => 'entreprise-sans-attestation@example.com']);

        // Avec attestation : compte créé et horodatage posé.
        $this->post('/register', [
            'name' => 'Martin',
            'prenom' => 'Camille',
            'email' => 'avec-attestation@example.com',
            'telephone' => '5145558890',
            'adresse' => '123 rue du Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'age_attestation' => '1',
            'terms' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull(User::where('email', 'avec-attestation@example.com')->first()?->age_attested_at);
    }
}

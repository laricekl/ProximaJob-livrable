<?php

namespace App\Http\Controllers\Auth;

use App\Support\SafeUpload;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Notification;
use App\Models\Entreprise;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Str;
use App\Models\EmailVerification;
use Illuminate\Support\Facades\Mail;
use App\Mail\EmailVerificationMail;


class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }


    public function entreprisecreate(): View
    {
        return view('auth.entreprise-register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'prenom' => ['required', 'string', 'max:20'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'telephone' => ['required', 'string', 'max:20'],
            'adresse' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'age_attestation' => ['required', 'accepted'],
            // Acceptation des conditions validée côté serveur (pas
            // seulement la case HTML) et horodatée ci-dessous.
            'terms' => ['accepted'],
            // Consentement infolettre facultatif et distinct (LCAP).
            'newsletter' => ['nullable', 'boolean'],
        ], [
            'age_attestation.required' => 'Vous devez confirmer avoir au moins 14 ans pour créer un compte.',
            'age_attestation.accepted' => 'Vous devez confirmer avoir au moins 14 ans pour créer un compte.',
            'terms.accepted' => 'Vous devez accepter les conditions d’utilisation et la politique de confidentialité pour créer un compte.',
        ]);

        // G1 : unicité courriel/téléphone vérifiée sans révéler lequel
        // des deux est déjà inscrit (message générique, clé neutre).
        $this->refuserSiCompteExistant($request->email, $request->telephone);

        $user = User::create([
            'name' => $request->name,
            'prenom' => $request->prenom,
            'email' => $request->email,
            'telephone' => $request->telephone,
            'adresse' => $request->adresse,
            'password' => Hash::make($request->password),
        ]);
        // Champs protégés (hors $fillable) posés par le code de confiance.
        // Consentements : conditions horodatées avec leur version ;
        // infolettre seulement si la case distincte était cochée.
        $user->forceFill([
            'email_verified_at' => null,
            'is_active' => false,
            'age_attested_at' => now(),
            'terms_accepted_at' => now(),
            'terms_version' => config('consentements.terms_version'),
            'newsletter_consent_at' => $request->boolean('newsletter') ? now() : null,
        ])->save();

        $candidateRole = Role::where('name', 'candidat')->first();
        if ($candidateRole) {
            $user->assignRole($candidateRole);
        }

        // Générer et sauvegarder le token AVEC LE MODÈLE
        $token = Str::random(60);
        
        EmailVerification::create([
            'email' => $user->email,
            // G3 : hachage SHA-256 en base, token en clair dans le courriel seulement
            'token' => hash('sha256', $token),
            'created_at' => now()
        ]);

        // Nettoyer les anciens tokens
        EmailVerification::cleanupExpired();

        // En local/staging, le service mail peut etre indisponible; l'inscription ne doit pas tomber en 500.
        try {
            Mail::to($user->email)->send(new EmailVerificationMail($token, $user));
        } catch (\Throwable $e) {
            \Log::warning('Email de verification candidat non envoye', [
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()->route('register')
            ->with('success', 'Un lien de vérification a été envoyé à votre adresse email.');

       /* Notification::create([
        'user_id' => $user->id,
        'role' => 'user',
        'title' => 'Bienvenue sur MatchJuste ! ',
        'message' => 'Complétez votre profil pour optimiser votre expérience et augmenter vos chances de succès.',
        'link' => 'javascript:void(0)',  
        'is_read' => false,
    ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('user.home', absolute: false));*/
    }



/*public function entrepreisestore(Request $request)
{
    $request->validate([
        'name' => 'required|string|max:255',
        'prenom' => 'required|string|max:20',
        'email' => 'required|email|max:255|unique:users',
        'telephone' => 'required|string|max:20',
        'adresse' => 'required|string|max:255',
        'password' => 'required|confirmed|min:8',
        'company_name' => 'required|string|max:255',
        'description' => 'nullable|string',
        'website' => 'nullable|url|max:255',
        'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        'neq' => 'required|string|max:255',
        
    ]);

    $user = User::create([
        'name' => $request->name,
        'prenom' => $request->prenom,
        'email' => $request->email,
        'telephone' => $request->telephone,
        'adresse' => $request->adresse,
        'password' => Hash::make($request->password),
        'is_active' => true,  
        'status' => 'pending', 
    ]);

    $role = Role::where('name', 'entreprise')->first();
    $user->assignRole($role);

    // Gestion du logo
    $logoPath = null;
    if ($request->hasFile('logo')) {
        $logo = $request->file('logo');
        $logoName = Str::slug($request->company_name) . '-logo-' . Str::uuid()->toString() . '.' . SafeUpload::extension($logo, ['jpg', 'png', 'gif']);
        $logo->move(public_path('assets/images/entreprises'), $logoName);
        $logoPath = 'assets/images/entreprises/' . $logoName;
    }

    

    // Création de l'entreprise
    Entreprise::create([
        'user_id' => $user->id,
        'company_name' => $companyName,
        'description' => $request->description,
        'website' => $request->website,
        'logo' => $logoPath,
        'neq' => $request->neq,
        'status' => 'pending',  
        'verified_at' => null,
    ]);


     // Notification pour l'administrateur
    $adminUsers = User::whereHas('roles', function($q) {
        $q->where('name', 'admin');
    })->get();

    foreach ($adminUsers as $admin) {
        Notification::create([
            'user_id' => $admin->id,
            'role' => 'admin',
            'title' => __('Nouvelle entreprise en attente de validation'),
            'message' => __('L\'entreprise "') . $request->company_name . __('" a demandé une inscription et attend votre validation.'),
            'link' => '/admin/users-details/'. $user->id,
            'is_read' => false,
        ]);
    }


    


    event(new Registered($user));
     $candidatRole = Role::where('name', 'candidat')->first();
    if ($candidatRole && $user->hasRole('candidat')) {
        $user->removeRole($candidatRole);
    }
   // Auth::login($user);

   // return redirect()->route('offres.publies')->with('success', 'Compte entreprise créé avec succès !');

       return redirect()->route('login')->with([
        'success' => 'Votre inscription a été soumise avec succès ! Votre compte est en attente de validation par nos administrateurs. Vous recevrez un email une fois votre compte activé.'
    ]);
}*/


public function entrepreisestore(Request $request)
{
    $request->validate([
        'name' => 'required|string|max:255',
        'prenom' => 'required|string|max:255',
        'email' => 'required|email|max:255',
        'telephone' => 'required|string|max:20',
        'adresse' => 'required|string|max:255',
        // G6 : même politique renforcée que les candidats
        // (Password::defaults(), durcie en production).
        'password' => ['required', 'confirmed', Rules\Password::defaults()],
        'company_name' => 'required|string|max:255',
        'description' => 'nullable|string',
        'website' => 'nullable|url|max:255',
        'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        'neq' => 'required|string|max:255',
        'age_attestation' => ['required', 'accepted'],
        // Acceptation des conditions validée côté serveur et horodatée.
        'terms' => ['accepted'],
        // Consentement infolettre facultatif et distinct (LCAP).
        'newsletter' => ['nullable', 'boolean'],
    ], [
        'age_attestation.required' => 'Vous devez confirmer avoir au moins 14 ans pour créer un compte.',
        'age_attestation.accepted' => 'Vous devez confirmer avoir au moins 14 ans pour créer un compte.',
        'terms.accepted' => 'Vous devez accepter les conditions d’utilisation et la politique de confidentialité pour créer un compte.',
    ]);

    // G1 : doublon de courriel signalé par un message générique.
    $this->refuserSiCompteExistant($request->email, null);

    // G16 : refus d'une entreprise dont le nom normalisé (casse,
    // accents, espaces, ponctuation, homoglyphes évidents) ou le NEQ
    // normalisé correspond à une entreprise déjà inscrite.
    $companyName = $this->nettoyerNomEntreprise($request->company_name);
    $this->refuserSiEntrepriseExistante($companyName, $request->neq);

    $user = User::create([
        'name' => $request->name,
        'prenom' => $request->prenom,
        'email' => $request->email,
        'telephone' => $request->telephone,
        'adresse' => $request->adresse,
        'password' => Hash::make($request->password),
    ]);
    // Inactif tant que le courriel n'est pas vérifié (champs protégés,
    // hors $fillable : forceFill par le code de confiance).
    $user->forceFill([
        'is_active' => false,
        'status' => 'email_verification_pending',
        'email_verified_at' => null,
        'age_attested_at' => now(),
        'terms_accepted_at' => now(),
        'terms_version' => config('consentements.terms_version'),
        'newsletter_consent_at' => $request->boolean('newsletter') ? now() : null,
    ])->save();

    $role = Role::where('name', 'entreprise')->first();
    $user->assignRole($role);

    // Gestion du logo
    $logoPath = null;
    if ($request->hasFile('logo')) {
        $logo = $request->file('logo');
        $logoName = Str::slug($request->company_name) . '-logo-' . Str::uuid()->toString() . '.' . SafeUpload::extension($logo, ['jpg', 'png', 'gif']);
        $logo->move(public_path('assets/images/entreprises'), $logoName);
        $logoPath = 'assets/images/entreprises/' . $logoName;
    }

    // Création de l'entreprise
    $entreprise = Entreprise::create([
        'user_id' => $user->id,
        'company_name' => $companyName,
        'description' => $request->description,
        'website' => $request->website,
        'logo' => $logoPath,
        'neq' => $request->neq,
    ]);
    $entreprise->forceFill([
        'status' => 'email_verification_pending',
        'verified_at' => null,
    ])->save();

    // Générer et sauvegarder le token AVEC LE MODÈLE
    $token = Str::random(60);
    
    EmailVerification::create([
        'email' => $user->email,
        // G3 : hachage SHA-256 en base, token en clair dans le courriel seulement
        'token' => hash('sha256', $token),
        'created_at' => now()
    ]);

    // Nettoyer les anciens tokens
    EmailVerification::cleanupExpired();

    // Nettoyage du rôle candidat si existant
    $candidatRole = Role::where('name', 'candidat')->first();
    if ($candidatRole && $user->hasRole('candidat')) {
        $user->removeRole($candidatRole);
    }

    // En local/staging, le service mail peut etre indisponible; l'inscription ne doit pas tomber en 500.
    try {
        Mail::to($user->email)->send(new EmailVerificationMail($token, $user));
    } catch (\Throwable $e) {
        \Log::warning('Email de verification entreprise non envoye', [
            'email' => $user->email,
            'company_name' => $request->company_name,
            'error' => $e->getMessage(),
        ]);
    }

    // Redirection vers la page de confirmation d'envoi d'email
    return redirect()->route('enterprise.verification.notice')->with([
        'email' => $user->email,
        'company_name' => $request->company_name
    ]);
}



    /**
     * G1 : refuse l'inscription si le courriel (ou le téléphone, pour les
     * candidats) est déjà inscrit, sans révéler lequel des deux.
     */
    private function refuserSiCompteExistant(?string $email, ?string $telephone): void
    {
        $existe = User::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim((string) $email))])
            ->when($telephone, fn ($q) => $q->orWhere('telephone', $telephone))
            ->exists();

        if ($existe) {
            throw ValidationException::withMessages([
                'inscription' => 'Impossible de créer un compte avec ces informations. Si vous avez déjà un compte, connectez-vous ou utilisez la réinitialisation du mot de passe.',
            ]);
        }
    }

    /**
     * G16 : normalisation d'un nom d'entreprise pour comparaison :
     * homoglyphes évidents (cyrillique/grec/pleine largeur) ramenés au
     * latin, accents retirés, casse et ponctuation ignorées. Validation
     * applicative seulement, sans migration destructive.
     */
    private function normaliserNomEntreprise(string $nom): string
    {
        $homoglyphes = [
            'а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c',
            'х' => 'x', 'у' => 'y', 'і' => 'i', 'ј' => 'j', 'ѕ' => 's',
            'А' => 'A', 'В' => 'B', 'Е' => 'E', 'К' => 'K', 'М' => 'M',
            'Н' => 'H', 'О' => 'O', 'Р' => 'P', 'С' => 'C', 'Т' => 'T',
            'Х' => 'X', 'І' => 'I', 'Ј' => 'J', 'Ѕ' => 'S',
            'α' => 'a', 'ε' => 'e', 'ι' => 'i', 'ο' => 'o', 'ρ' => 'p',
            'τ' => 't', 'υ' => 'u', 'χ' => 'x', 'ν' => 'v', 'κ' => 'k',
            'Α' => 'A', 'Β' => 'B', 'Ε' => 'E', 'Η' => 'H', 'Ι' => 'I',
            'Κ' => 'K', 'Μ' => 'M', 'Ν' => 'N', 'Ο' => 'O', 'Ρ' => 'P',
            'Τ' => 'T', 'Χ' => 'X', 'Ζ' => 'Z',
        ];

        $nom = strtr($nom, $homoglyphes);
        $nom = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $nom) ?? $nom;
        // Pleine largeur (U+FF01..U+FF5E) vers ASCII
        $nom = preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', function ($m) {
            return chr(mb_ord($m[0], 'UTF-8') - 0xFEE0);
        }, $nom) ?? $nom;

        $nom = Str::ascii($nom);

        return preg_replace('/[^a-z0-9]/', '', Str::lower($nom)) ?? '';
    }

    private function normaliserNeq(?string $neq): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii((string) $neq))) ?? '';
    }

    private function nettoyerNomEntreprise(string $nom): string
    {
        $nom = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $nom) ?? $nom;

        return trim(preg_replace('/\s+/u', ' ', $nom) ?? $nom);
    }

    private function refuserSiEntrepriseExistante(string $companyName, ?string $neq): void
    {
        $nomNormalise = $this->normaliserNomEntreprise($companyName);
        $neqNormalise = $this->normaliserNeq($neq);

        foreach (Entreprise::query()->select(['company_name', 'neq'])->cursor() as $existante) {
            if ($nomNormalise !== '' && $this->normaliserNomEntreprise((string) $existante->company_name) === $nomNormalise) {
                throw ValidationException::withMessages([
                    'company_name' => 'Une entreprise portant ce nom est déjà inscrite. Si c\'est la vôtre, connectez-vous ou contactez notre assistance.',
                ]);
            }

            if ($neqNormalise !== '' && $this->normaliserNeq($existante->neq) === $neqNormalise) {
                throw ValidationException::withMessages([
                    'neq' => 'Une entreprise avec ce NEQ est déjà inscrite. Si c\'est la vôtre, connectez-vous ou contactez notre assistance.',
                ]);
            }
        }
    }
}

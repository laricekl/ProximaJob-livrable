<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    public function redirectToProvider($provider, Request $request)
    {
        if (! $this->isProviderConfigured($provider)) {
            return redirect()
                ->route('login')
                ->with('error', ucfirst($provider).' n\'est pas encore disponible sur cette version.');
        }

        try {
            // Stocker le mode (login ou register) et le rôle en session
            $mode = in_array($request->query('mode'), ['login', 'register'], true)
                ? $request->query('mode')
                : 'login';
            $requestedRole = $request->query('role', 'candidat');

            if ($mode === 'register' && $requestedRole !== 'candidat') {
                return redirect()
                    ->route('entreprise.register')
                    ->with('info', 'Créez votre compte entreprise avec le formulaire sécurisé.');
            }

            $role = 'candidat';

            // Création de compte via OAuth : mêmes acceptations que le
            // formulaire courriel, recueillies AVANT la redirection et
            // conservées en session jusqu'au callback. Sans elles, pas
            // de redirection — donc pas de création sans acceptation.
            if ($mode === 'register') {
                $accepted = fn (string $key) => in_array($request->query($key), ['1', 'on', 'yes', 'true'], true);
                if (! $accepted('terms') || ! $accepted('age_attestation')) {
                    return redirect()->route('register')
                        ->with('error', 'Pour créer un compte, confirmez votre âge et acceptez les conditions d’utilisation et la politique de confidentialité.');
                }
                session([
                    'oauth_terms_accepted_at' => now()->toDateTimeString(),
                    'oauth_terms_version' => config('consentements.terms_version'),
                    'oauth_age_attested_at' => now()->toDateTimeString(),
                    'oauth_newsletter_consent_at' => $accepted('newsletter') ? now()->toDateTimeString() : null,
                ]);
            }

            session(['oauth_mode' => $mode]);
            session(['oauth_role' => $role]);

            return Socialite::driver($provider)->redirect();
        } catch (Exception $e) {
            return redirect()->route('login')->with('error', 'Erreur lors de la redirection vers '.$provider);
        }
    }

    public function handleProviderCallback($provider)
    {
        if (! $this->isProviderConfigured($provider)) {
            return redirect()->route('login')->with('error', 'Ce fournisseur de connexion n’est pas disponible.');
        }

        try {
            $socialUser = Socialite::driver($provider)->user();

            // Récupérer le mode et rôle depuis la session
            $mode = session('oauth_mode', 'login');
            $role = session('oauth_role', 'candidat');

            if (! $socialUser->getId() || ! $socialUser->getEmail()) {
                return redirect()->route('login')
                    ->with('error', 'Le fournisseur n’a pas transmis les informations nécessaires. Connectez-vous avec votre courriel et mot de passe.');
            }

            // Identité OAuth d'abord : (provider, provider_id). Le courriel seul
            // ne suffit jamais à ouvrir un compte existant.
            $linkedUser = User::where('provider', $provider)
                ->where('provider_id', (string) $socialUser->getId())
                ->first();
            $emailUser = User::where('email', $socialUser->getEmail())->first();

            if ($mode === 'register') {
                return $this->handleRegister($socialUser, $provider, $role, $linkedUser ?? $emailUser);
            }

            return $this->handleLogin($socialUser, $provider, $linkedUser, $emailUser);
        } catch (Exception $e) {
            Log::warning('Échec de connexion OAuth', [
                'provider' => $provider,
                'exception' => get_class($e),
            ]);

            return redirect()->route('login')->with('error', 'La connexion externe a échoué. Veuillez réessayer.');
        } finally {
            // Nettoyer la session
            session()->forget([
                'oauth_mode', 'oauth_role',
                'oauth_terms_accepted_at', 'oauth_terms_version',
                'oauth_age_attested_at', 'oauth_newsletter_consent_at',
            ]);
        }
    }

    private function handleRegister($socialUser, $provider, $role, $existingUser)
    {
        if ($existingUser) {
            // L'utilisateur existe déjà
            return redirect()->route('register')->with('error', 'Un compte avec cette adresse email existe déjà. Connectez-vous plutôt.');
        }

        // Acceptations recueillies avant la redirection (voir
        // redirectToProvider) : sans elles en session — callback direct,
        // session expirée — la création est refusée, jamais présumée.
        $termsAcceptedAt = session('oauth_terms_accepted_at');
        $ageAttestedAt = session('oauth_age_attested_at');
        if (! $termsAcceptedAt || ! $ageAttestedAt) {
            return redirect()->route('register')
                ->with('error', 'Pour créer un compte, confirmez votre âge et acceptez les conditions d’utilisation et la politique de confidentialité.');
        }
        // Créer un nouvel utilisateur. Mot de passe aléatoire fort : le compte
        // ne doit pas être ouvrable par mot de passe deviné.
        $user = User::create([
            'name' => $socialUser->getName(),
            'email' => $socialUser->getEmail(),
            'avatar' => $socialUser->getAvatar(),
            'password' => Hash::make(Str::random(64)),
        ]);
        // Champs protégés (hors $fillable) : liaison fournisseur et
        // vérification du courriel posées par le code de confiance.
        $user->forceFill([
            'provider' => $provider,
            'provider_id' => (string) $socialUser->getId(),
            'email_verified_at' => $this->emailVerifiedByProvider($socialUser, $provider) ? now() : null,
            'age_attested_at' => $ageAttestedAt,
            'terms_accepted_at' => $termsAcceptedAt,
            'terms_version' => session('oauth_terms_version') ?: config('consentements.terms_version'),
            'newsletter_consent_at' => session('oauth_newsletter_consent_at'),
        ])->save();
        $user->syncRoles(['candidat']);

        Auth::login($user);

        return redirect()->route('user.home', absolute: false)->with('success', 'Compte créé avec succès via '.ucfirst($provider).' !');
    }

    private function handleLogin($socialUser, $provider, $linkedUser, $emailUser)
    {
        $user = $linkedUser;

        if (! $user) {
            if (! $emailUser) {
                return redirect()->route('register')->with('info', 'Aucun compte trouvé avec cette adresse email. Inscrivez-vous d\'abord.');
            }

            // Première liaison à un compte existant : seulement si le
            // fournisseur garantit que le courriel est vérifié. Sinon, un
            // attaquant inscrivant le courriel de la victime chez le
            // fournisseur prendrait le compte.
            if (! $this->emailVerifiedByProvider($socialUser, $provider)) {
                return redirect()->route('login')
                    ->with('error', 'Connectez-vous d’abord avec votre courriel et mot de passe pour lier ce fournisseur.');
            }

            if ($emailUser->provider && $emailUser->provider_id) {
                return redirect()->route('login')
                    ->with('error', 'Ce compte est déjà lié à un autre fournisseur de connexion.');
            }

            $user = $emailUser;
        }

        // La connexion sociale est réservée aux candidats actifs : jamais
        // admin, Marketing ou entreprise (pas de contournement du 2FA admin).
        if ($user->hasAnyRole(['admin', 'Marketing', 'entreprise'])) {
            Log::warning('Connexion OAuth refusée pour un rôle non candidat', [
                'provider' => $provider,
                'user_id' => $user->id,
            ]);

            return redirect()->route('login')
                ->with('error', 'Cette connexion externe n’est pas permise pour ce type de compte.');
        }

        if ($user->status !== null && $user->status !== 'Actif') {
            return redirect()->route('login')
                ->with('error', 'Ce compte n’est pas actif. Contactez le support.');
        }

        $user->forceFill([
            'provider' => $provider,
            'provider_id' => (string) $socialUser->getId(),
            'avatar' => $socialUser->getAvatar(),
        ])->save();

        Auth::login($user);

        return redirect()->intended(route('dashboard', absolute: false))
            ->with('success', 'Connexion réussie avec '.ucfirst($provider).' !');
    }

    /**
     * Le fournisseur garantit-il que l'adresse courriel est vérifiée ?
     * Google transmet le claim email_verified ; Facebook ne transmet pas de
     * claim équivalent, donc on ne lui accorde pas la liaison automatique.
     */
    private function emailVerifiedByProvider($socialUser, string $provider): bool
    {
        $raw = $socialUser->user ?? [];

        if (is_array($raw)) {
            foreach (['email_verified', 'verified_email'] as $claim) {
                if (array_key_exists($claim, $raw)) {
                    return filter_var($raw[$claim], FILTER_VALIDATE_BOOLEAN);
                }
            }
        }

        return false;
    }

    private function isProviderConfigured(string $provider): bool
    {
        $supportedProviders = ['google', 'facebook'];

        if (! in_array($provider, $supportedProviders, true)) {
            return false;
        }

        $service = config("services.{$provider}");

        return filled($service['client_id'] ?? null)
            && filled($service['client_secret'] ?? null)
            && filled($service['redirect'] ?? null);
    }
}

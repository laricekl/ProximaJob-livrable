<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Mail\EmailVerificationMail;
use App\Models\Entreprise;
use App\Models\Notification;
 


class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     * (Pour le système de vérification intégré Laravel)
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('infos.cv', absolute: false).'?verified=1')->with('success', 'Complétez votre profil CV pour débloquer le matching IA.');
        }

        if ($request->user()->markEmailAsVerified()) {
            event(new Verified($request->user()));
        }

        return redirect()->intended(route('infos.cv', absolute: false).'?verified=1')->with('success', 'Complétez votre profil CV pour débloquer le matching IA.');
    }

    /**
     * Vérification d'email via token personnalisé
     */
   /* public function verify($token)
    {
        // Utiliser la méthode du modèle
        $verification = EmailVerification::findByToken($token);

        if (!$verification) {
            return redirect()->route('register')
                ->with('error', 'Lien de vérification invalide ou expiré.');
        }

        // Activer l'utilisateur
        $user = User::where('email', $verification->email)->first();
        
        if ($user) {
            $user->update([
                'email_verified_at' => now(),
                'is_active' => true
            ]);

            // Supprimer le token utilisé
            $verification->delete();

            Auth::login($user);

            return redirect()->route('dashboard')
                ->with('success', 'Email vérifié avec succès ! Votre compte est maintenant actif.');
        }

        return redirect()->route('register')
            ->with('error', 'Utilisateur non trouvé.');
    }*/

 public function verify($token)
{ 
    // G3 : les tokens sont stockés hachés (SHA-256) ; on compare le
    // hachage du token reçu. Les anciens liens en clair en circulation
    // avant ce correctif ne fonctionneront plus (validité 24 h, un
    // nouveau lien peut être demandé via le renvoi de vérification).
    $verification = EmailVerification::where('token', hash('sha256', (string) $token))
        ->where('created_at', '>', now()->subHours(24)) // Token valide 24h
        ->first();

    if (!$verification) {
        return redirect()->route('verification.notice')->with([
            'error' => 'Le lien de vérification est invalide ou a expiré. Veuillez demander un nouveau lien.'
        ]);
    }

    // Trouver l'utilisateur
    $user = User::where('email', $verification->email)->first();

    if (!$user) {
        return redirect()->route('welcome')->with('error_alert', 'Utilisateur introuvable.');
    }

    // Vérifier si l'email est déjà vérifié
    if ($user->email_verified_at) {
        $verification->delete();

        return redirect()->route('login')
            ->with('info', 'Cette adresse est déjà vérifiée. Connectez-vous avec vos identifiants.');
    }

    // SI C'EST UN CANDIDAT
    if ($user->hasRole('candidat')) {
        // Vérifier l'email. N'activer le compte que s'il n'est pas dans
        // un état bloqué (ex. suspendu) : une re-vérification après
        // changement d'adresse (G11) ne doit pas réactiver un compte
        // suspendu par l'administration.
        $updates = ['email_verified_at' => now()];
        if (in_array($user->status, [null, '', 'Actif', 'email_verification_pending'], true)) {
            $updates['status'] = 'Actif';
            $updates['is_active'] = true;
        }
        $user->forceFill($updates)->save();

        // Supprimer le token utilisé
        $verification->delete();

        // G4 : ne plus connecter automatiquement qui clique le lien.
        // Si la session courante est déjà celle de cet utilisateur
        // (changement d'adresse), on la conserve ; si c'est celle d'un
        // autre compte, on la ferme avant de renvoyer vers le login.
        if (Auth::check() && Auth::id() === $user->id) {
            return redirect()->route('welcome')
                ->with('success', 'Votre adresse courriel est vérifiée.');
        }
        if (Auth::check()) {
            Auth::logout();
        }

        return redirect()->route('login')
            ->with('success', 'Votre adresse courriel est vérifiée. Connectez-vous avec vos identifiants.');
    }
    
    // SINON (C'EST UNE ENTREPRISE)

    $entreprise = Entreprise::where('user_id', $user->id)->first();

    // G11 : seule la première vérification (inscription) passe le compte
    // en attente de validation admin. Une re-vérification après
    // changement d'adresse ne rétrograde pas une entreprise déjà
    // approuvée et ne re-notifie pas les administrateurs.
    $premiereVerification = $user->status === 'email_verification_pending';

    if (! $premiereVerification) {
        $user->forceFill(['email_verified_at' => now()])->save();
        $verification->delete();

        if (Auth::check() && Auth::id() === $user->id) {
            return redirect()->route('welcome')
                ->with('success', 'Votre adresse courriel est vérifiée.');
        }
        if (Auth::check()) {
            Auth::logout();
        }

        return redirect()->route('login')
            ->with('success', 'Votre adresse courriel est vérifiée. Connectez-vous avec vos identifiants.');
    }

    // Vérifier l'email pour l'entreprise (reste en attente de validation admin)
    $user->forceFill([
        'email_verified_at' => now(),
        'status' => 'pending',
        'is_active' => true
    ])->save();

    // Mettre à jour l'entreprise
    if ($entreprise) {
        $entreprise->forceFill(['status' => 'pending'])->save();
    }

    // Supprimer le token utilisé
    $verification->delete();

    // Notification pour l'administrateur (maintenant que l'email est vérifié)
    $adminUsers = User::whereHas('roles', function($q) {
        $q->where('name', 'admin');
    })->get();

    foreach ($adminUsers as $admin) {
        Notification::create([
            'user_id' => $admin->id,
            'role' => 'admin',
            'title' => __('Nouvelle entreprise en attente de validation'),
            'message' => __('L\'entreprise "') . ($entreprise->company_name ?? 'N/A') . __('" a confirmé son email et attend votre validation.'),
            'link' => '/admin/users-details/'. $user->id,
            'is_read' => false,
        ]);
    }

    // DÉCONNECTER l'utilisateur s'il est connecté (au cas où)
    if (Auth::check()) {
        Auth::logout();
    }

    // Rediriger vers la page d'accueil avec Sweet Alert (seulement pour les entreprises)
    return redirect()->route('welcome')->with('success_alert', [
        'title' => 'Email vérifié avec succès !',
        'message' => 'Votre inscription pour l\'entreprise "' . ($entreprise->company_name ?? 'N/A') . '" est maintenant en attente de validation par nos administrateurs. Vous recevrez un email une fois votre compte activé.',
        'company_name' => $entreprise->company_name ?? 'N/A'
    ]);
}

    /**
     * Renvoyer l'email de vérification
     */
    public function resend(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $user = User::where('email', $request->email)
            ->whereNull('email_verified_at')
            ->first();

        if ($user) {
            // Supprimer l'ancien token s'il existe
            EmailVerification::where('email', $user->email)->delete();

            // Créer un nouveau token (G3 : hachage SHA-256 en base,
            // token en clair uniquement dans le courriel)
            $token = Str::random(60);

            EmailVerification::create([
                'email' => $user->email,
                'token' => hash('sha256', $token),
                'created_at' => now()
            ]);

            try {
                Mail::to($user->email)->send(new EmailVerificationMail($token, $user));
            } catch (\Throwable $e) {
                \Log::warning('Renvoi du courriel de vérification échoué', [
                    'error' => $e->getMessage(),
                ]);
            }

        }

        return back()->with('success', 'Si cette adresse nécessite une vérification, un nouveau lien vient d’être envoyé.');
    }

    /**
     * Afficher le formulaire pour renvoyer la vérification
     */
    public function showResendForm()
    {
        return view('auth.resend-verification');
    }


}

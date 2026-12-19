<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\EmailVerificationMail;
use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ResendVerificationEmailController extends Controller
{
    /**
     * Renvoyer l'email de vérification (sans authentification)
     */
    public function store(Request $request)
    {
        // G1 : pas de règle `exists` ni de messages distincts — la réponse
        // est identique que l'adresse soit inconnue, déjà vérifiée ou en
        // attente, pour ne pas permettre l'énumération des comptes.
        $request->validate([
            'email' => 'required|email'
        ]);

        $user = User::where('email', $request->email)->first();

        if ($user && ! $user->email_verified_at && $user->status === 'email_verification_pending') {
            // Supprimer les anciens tokens pour cet email
            EmailVerification::where('email', $user->email)->delete();

            // G3 : seul le hachage SHA-256 du token est stocké en base ;
            // le token en clair ne voyage que dans le courriel.
            $token = Str::random(60);

            EmailVerification::create([
                'email' => $user->email,
                'token' => hash('sha256', $token),
                'created_at' => now()
            ]);

            // Nettoyer les anciens tokens expirés
            EmailVerification::cleanupExpired();

            // Envoyer l'email (un échec d'envoi ne doit pas révéler
            // l'existence du compte ni produire une 500)
            try {
                Mail::to($user->email)->send(new EmailVerificationMail($token, $user));
            } catch (\Throwable $e) {
                \Log::warning('Renvoi du courriel de vérification échoué', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return back()->with('message', 'Si cette adresse nécessite une vérification, un nouveau lien vient d\'être envoyé. Veuillez vérifier votre boîte de réception et vos spams.');
    }
}
<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        // G1 : réponse strictement identique que le compte existe ou non
        // (et même si le courtier throttle l'envoi) pour ne pas permettre
        // l'énumération des adresses inscrites.
        Password::sendResetLink(
            $request->only('email')
        );

        return back()->with('status', 'Si un compte est associé à cette adresse, un lien de réinitialisation vient d\'être envoyé. Vérifiez votre boîte de réception et vos courriels indésirables.');
    }
}

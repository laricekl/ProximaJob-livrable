<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Désinscription de l'infolettre (LCAP) : lien signé dans chaque courriel
 * commercial. Le GET affiche une confirmation (les scanners de courriel
 * qui pré-chargent les liens ne désinscrivent donc personne par accident) ;
 * le POST retire le consentement immédiatement (newsletter_consent_at
 * repasse à NULL, donc plus aucun envoi de campagne).
 */
class NewsletterUnsubscribeController extends Controller
{
    public function show(User $user): View
    {
        return view('newsletter.desinscription', ['user' => $user]);
    }

    public function unsubscribe(Request $request, User $user): RedirectResponse
    {
        $user->forceFill(['newsletter_consent_at' => null])->save();

        return redirect()->route('newsletter.unsubscribe.done');
    }

    public function done(): View
    {
        return view('newsletter.desinscription-confirmee');
    }
}

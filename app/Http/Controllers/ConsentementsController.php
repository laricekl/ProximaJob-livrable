<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Consentements du candidat (page distincte du profil) :
 * infolettre (LCAP), matching automatique et traitement par IA.
 * Tous désactivés par défaut (NULL) ; cocher horodate, décocher retire
 * immédiatement. L'horodatage d'origine est conservé si déjà consenti.
 */
class ConsentementsController extends Controller
{
    /** @var array<string, string> champ du formulaire => colonne */
    private array $fields = [
        'newsletter' => 'newsletter_consent_at',
        'auto_matching' => 'auto_matching_consent_at',
        'ai_processing' => 'ai_processing_consent_at',
    ];

    public function index(Request $request): View
    {
        return view('user.consentements', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'newsletter' => ['nullable', 'boolean'],
            'auto_matching' => ['nullable', 'boolean'],
            'ai_processing' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $changes = [];
        foreach ($this->fields as $field => $column) {
            $changes[$column] = $request->boolean($field)
                ? ($user->{$column} ?? now())
                : null;
        }
        $user->forceFill($changes)->save();

        return redirect()->route('user.consentements')
            ->with('success', 'Vos consentements ont été mis à jour. Tout retrait prend effet immédiatement.');
    }
}

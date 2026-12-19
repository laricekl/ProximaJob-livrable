<?php

namespace App\Http\Controllers;

use App\Models\Ressource;
use App\Models\User;
use Illuminate\Http\Request;

class RessourcesController extends Controller
{
    /**
     * Niveaux d'accès (`ressources.access` : gratuit|premium|entreprise,
     * validés par AdminOperationsController) visibles par l'utilisateur.
     *
     * La page est publique : un visiteur (ou un candidat sans forfait)
     * ne voit que le gratuit, lien direct compris. « premium » exige le
     * forfait Pro actif (même règle que EnsureCandidatePremium),
     * « entreprise » le rôle entreprise ou le forfait Entreprise actif.
     * Un admin voit tout (il gère la bibliothèque).
     *
     * @return list<string>
     */
    private function allowedAccess(?User $user): array
    {
        $allowed = ['gratuit'];

        if (! $user) {
            return $allowed;
        }

        if ($user->isAdmin()) {
            return ['gratuit', 'premium', 'entreprise'];
        }

        if ($user->hasCurrentPlan('Pro')) {
            $allowed[] = 'premium';
        }

        if ($user->isEntreprise() || $user->hasCurrentPlan('Entreprise')) {
            $allowed[] = 'entreprise';
        }

        return $allowed;
    }

    public function index(Request $request)
    {
        $allowedAccess = $this->allowedAccess($request->user());

        $ressources = Ressource::whereIn('access', $allowedAccess)
            ->orderBy('created_at', 'desc')
            ->get();

        // Statistiques limitées aux ressources visibles par l'utilisateur.
        $stats = [
            'offre_emploi' => Ressource::whereIn('access', $allowedAccess)->where('type', 'offre_emploi')->count(),
            'document' => Ressource::whereIn('access', $allowedAccess)->where('type', 'document')->count(),
            'video' => Ressource::whereIn('access', $allowedAccess)->where('type', 'video')->count(),
            'lien' => Ressource::whereIn('access', $allowedAccess)->where('type', 'lien')->count(),
        ];

        return view('ressources.ressources', compact('ressources', 'stats', 'allowedAccess'));
    }

    // Méthode AJAX pour filtrer les ressources
    public function filter(Request $request)
    {
        $query = Ressource::query()
            ->whereIn('access', $this->allowedAccess($request->user()));

        // Filtre par type
        if ($request->has('type') && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        // Filtre par recherche
        if ($request->has('search') && !empty($request->search)) {
            $query->where(function($q) use ($request) {
                $q->where('titre', 'LIKE', \App\Support\LikeSearch::contains($request->search))
                  ->orWhere('description', 'LIKE', \App\Support\LikeSearch::contains($request->search));
            });
        }

        $ressources = $query->orderBy('created_at', 'desc')->get();

        return response()->json([
            'success' => true,
            'resources' => $ressources,
            'count' => $ressources->count()
        ]);
    }
}

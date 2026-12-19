@extends('layouts.entreprise')
@section('title', __('Abonnements'))
@section('content')
  @php
    $activeSubscriptions = $subscriptionStats['active'] ?? 0;
    $expiredSubscriptions = $subscriptionStats['expired'] ?? 0;
  @endphp

  <div>
    <section class="py-8 px-4 md:px-10">
      <div class="max-w-7xl mx-auto">
        <div class="mb-8">
          <h1 class="text-2xl font-bold font-serif text-primary mb-2">{{ __('Mes abonnements') }}</h1>
          <p class="text-sm text-on-surface-variant">{{ __('Consultez vos forfaits payants actifs et l’historique associé à votre compte entreprise.') }}</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
          <div class="card-glow rounded-2xl p-6">
            <p class="text-2xl font-bold text-primary">{{ $subscriptionStats['total'] ?? $userAbonnements->total() }}</p>
            <p class="text-sm text-on-surface-variant mt-1">{{ __('Forfaits utilisés') }}</p>
          </div>
          <div class="card-glow rounded-2xl p-6">
            <p class="text-2xl font-bold text-secondary-container">{{ $activeSubscriptions }}</p>
            <p class="text-sm text-on-surface-variant mt-1">{{ __('Forfaits actifs') }}</p>
          </div>
          <div class="card-glow rounded-2xl p-6">
            <p class="text-2xl font-bold text-primary">{{ $expiredSubscriptions }}</p>
            <p class="text-sm text-on-surface-variant mt-1">{{ __('Forfaits expirés') }}</p>
          </div>
        </div>

        @if ($enterprisePlan && $activeSubscriptions === 0)
          <div class="card-glow rounded-2xl p-6 mb-8 flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
            <div>
              <p class="text-xs font-black uppercase tracking-widest text-secondary-container">{{ __('Forfait entreprise') }}</p>
              <h2 class="mt-1 text-xl font-bold text-primary">{{ __($enterprisePlan->nom) }} — {{ $enterprisePlan->prix_formatte }} <span class="text-sm font-normal text-on-surface-variant">({{ __('TPS et TVQ en sus') }})</span></h2>
              <p class="mt-1 text-sm text-on-surface-variant">{{ __($enterprisePlan->description) }}</p>
              <p class="mt-3 text-xs font-black uppercase tracking-widest text-secondary-container">{{ __('Récapitulatif avant paiement') }}</p>
              @php
                $prixAvantTaxes = (float) $enterprisePlan->montant;
                $tps = round($prixAvantTaxes * 0.05, 2);
                $tvq = round($prixAvantTaxes * 0.09975, 2);
                $totalEstime = $prixAvantTaxes + $tps + $tvq;
                $fmtMontant = fn ($m) => number_format($m, 2, ',', ' ') . ' $ CAD';
              @endphp
              <dl class="mt-4 space-y-1 text-sm text-on-surface-variant">
                <div class="flex justify-between gap-4"><dt>{{ __('Forfait') }}</dt><dd class="font-semibold text-primary">{{ __($enterprisePlan->nom) }}</dd></div>
                <div class="flex justify-between gap-4"><dt>{{ __('Prix avant taxes') }}</dt><dd>{{ $fmtMontant($prixAvantTaxes) }}</dd></div>
                <div class="flex justify-between gap-4"><dt>{{ __('TPS (5 %)') }}</dt><dd>{{ $fmtMontant($tps) }}</dd></div>
                <div class="flex justify-between gap-4"><dt>{{ __('TVQ (9,975 %)') }}</dt><dd>{{ $fmtMontant($tvq) }}</dd></div>
                <div class="flex justify-between gap-4 border-t border-outline-variant/20 pt-1"><dt class="font-semibold text-primary">{{ __('Total estimé, taxes comprises') }}</dt><dd class="font-bold text-primary">{{ $fmtMontant($totalEstime) }}</dd></div>
              </dl>
              <p class="mt-2 text-xs text-on-surface-variant">{{ __('Durée : 365 jours à compter de l’activation, automatique dès la confirmation du paiement.') }}</p>
              <p class="mt-1 text-xs text-on-surface-variant">{{ __('Paiement unique par Stripe, sans renouvellement automatique ni prélèvement récurrent. Annulation possible en tout temps : l’accès demeure actif jusqu’au terme déjà payé, sans remboursement automatique (voir la politique de remboursement).') }} <a href="{{ route('remboursement') }}" target="_blank" rel="noopener" class="font-semibold text-secondary-container hover:underline">{{ __('politique de remboursement') }}</a></p>
            </div>
            <form method="POST" action="{{ route('entreprise.abonnements.souscrire') }}">
              @csrf
              <input type="hidden" name="abonnement_id" value="{{ $enterprisePlan->id }}">
              <button class="inline-flex items-center gap-2 px-5 py-3 bg-secondary-container text-white text-sm font-bold rounded-xl hover:bg-secondary transition-colors">
                <span class="material-symbols-outlined text-lg">workspace_premium</span>
                {{ __('Demander l’activation') }}
              </button>
            </form>
          </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-10">
          @forelse ($userAbonnements as $userAbonnement)
            @php
              $plan = $userAbonnement->abonnement;
              $isActive = $userAbonnement->effective_status === 'Actif';
            @endphp
            <div class="card-glow rounded-2xl overflow-hidden border-l-4 {{ $isActive ? 'border-l-success' : 'border-l-outline-variant' }}">
              <div class="p-6">
                <div class="flex justify-between items-start mb-4 gap-3">
                  <span class="px-3 py-1 {{ $userAbonnement->status_color }} text-xs font-semibold rounded-full">{{ __($userAbonnement->effective_status) }}</span>
                  <span class="text-xl font-bold text-primary">{{ $plan?->prix_formatte ?? __('Tarif indisponible') }}</span>
                </div>

                <h3 class="font-bold font-serif text-primary text-lg mb-3">{{ __($plan?->nom ?? 'Abonnement') }}</h3>

                @if ($plan?->description)
                  <p class="mb-4 text-sm text-on-surface-variant">{{ __($plan->description) }}</p>
                @endif

                <div class="space-y-2 text-sm text-on-surface-variant">
                  <div class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-outline">calendar_today</span> {{ __('Active le') }} {{ optional($userAbonnement->date_debut)->format('d/m/Y') ?? __('À confirmer') }}</div>
                  <div class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-outline">event</span> {{ __('Se termine le') }} {{ optional($userAbonnement->date_fin)->format('d/m/Y') ?? __('À confirmer') }}</div>
                  <div class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-outline">schedule</span> {{ __('Durée') }} {{ __($plan?->periode_formattee ?? __('non définie')) }}</div>
                </div>

                @if ($userAbonnement->effective_status === 'En attente' && (float) ($plan?->montant ?? 0) > 0)
                  @php
                    $prixAvantTaxes = (float) $plan->montant;
                    $tps = round($prixAvantTaxes * 0.05, 2);
                    $tvq = round($prixAvantTaxes * 0.09975, 2);
                    $totalEstime = $prixAvantTaxes + $tps + $tvq;
                    $fmtMontant = fn ($m) => number_format($m, 2, ',', ' ') . ' $ CAD';
                  @endphp
                  <div class="mt-5 rounded-xl bg-surface-container-low/50 p-4">
                    <p class="text-xs font-black uppercase tracking-widest text-secondary-container">{{ __('Récapitulatif avant paiement') }}</p>
                    <dl class="mt-2 space-y-1 text-sm text-on-surface-variant">
                      <div class="flex justify-between gap-4"><dt>{{ __('Forfait') }}</dt><dd class="font-semibold text-primary">{{ __($plan->nom) }}</dd></div>
                      <div class="flex justify-between gap-4"><dt>{{ __('Prix avant taxes') }}</dt><dd>{{ $fmtMontant($prixAvantTaxes) }}</dd></div>
                      <div class="flex justify-between gap-4"><dt>{{ __('TPS (5 %)') }}</dt><dd>{{ $fmtMontant($tps) }}</dd></div>
                      <div class="flex justify-between gap-4"><dt>{{ __('TVQ (9,975 %)') }}</dt><dd>{{ $fmtMontant($tvq) }}</dd></div>
                      <div class="flex justify-between gap-4 border-t border-outline-variant/20 pt-1"><dt class="font-semibold text-primary">{{ __('Total estimé, taxes comprises') }}</dt><dd class="font-bold text-primary">{{ $fmtMontant($totalEstime) }}</dd></div>
                    </dl>
                    <p class="mt-2 text-xs text-on-surface-variant">{{ __('Durée : 365 jours à compter de l’activation, automatique dès la confirmation du paiement.') }}</p>
                    <p class="mt-1 text-xs text-on-surface-variant">{{ __('Paiement unique par Stripe, sans renouvellement automatique ni prélèvement récurrent. Annulation possible en tout temps : l’accès demeure actif jusqu’au terme déjà payé, sans remboursement automatique (voir la politique de remboursement).') }}</p>
                  </div>
                  {{-- Validation HTML seulement : le contrôle serveur de
                       acceptation_conditions validée côté serveur (PaiementController)
                       (hors périmètre du lot contenu légal). --}}
                  <form method="POST" action="{{ route('paiement.checkout', $userAbonnement) }}" class="mt-4">
                    @csrf
                    <label class="flex items-start gap-2 text-sm text-on-surface-variant">
                      <input type="checkbox" name="acceptation_conditions" value="1" required class="mt-1">
                      <span>{{ __('J’accepte les') }} <a href="{{ route('terms') }}" target="_blank" rel="noopener" class="font-semibold text-secondary-container hover:underline">{{ __('Conditions d’utilisation') }}</a> {{ __('et la') }} <a href="{{ route('remboursement') }}" target="_blank" rel="noopener" class="font-semibold text-secondary-container hover:underline">{{ __('politique de remboursement') }}</a> {{ __('de MatchJuste, y compris le prix de 399 $ CAD, TPS et TVQ en sus, pour 365 jours sans renouvellement automatique.') }}</span>
                    </label>
                    <button class="mt-3 inline-flex w-full items-center justify-center gap-2 px-5 py-2.5 bg-secondary-container text-white text-sm font-bold rounded-xl hover:bg-secondary transition-colors">
                      <span class="material-symbols-outlined text-lg">payments</span> {{ __('Payer maintenant') }}
                    </button>
                  </form>
                @endif

                @if ($userAbonnement->status !== 'En attente')
                  <a href="{{ route('paiement.recu', $userAbonnement) }}" target="_blank" rel="noopener" class="mt-5 inline-flex w-full items-center justify-center gap-2 px-5 py-2.5 border border-outline-variant/30 text-primary text-sm font-bold rounded-xl hover:bg-surface-container-low transition-colors">
                    <span class="material-symbols-outlined text-lg">receipt_long</span> {{ __('Voir le reçu') }}
                  </a>
                @endif

                @if ($userAbonnement->effective_status === 'Annulé' && $userAbonnement->date_fin && $userAbonnement->date_fin->isFuture())
                  <p class="mt-3 text-sm text-on-surface-variant">{{ __('Abonnement annulé : il ne sera pas renouvelé. Votre accès reste actif jusqu’au') }} {{ $userAbonnement->date_fin->translatedFormat('d M Y') }}.</p>
                @endif
                @if (in_array($userAbonnement->effective_status, ['Actif', 'En attente'], true))
                  @php
                    $cancelConfirm = $userAbonnement->effective_status === 'Actif'
                      ? __('Annuler cet abonnement ? Il ne sera pas renouvelé et aucun remboursement automatique ne sera émis. Votre accès restera actif jusqu’au').' '.optional($userAbonnement->date_fin)->translatedFormat('d M Y').'.'
                      : __('Annuler cette demande d’abonnement ? Elle n’a pas encore été activée et aucun remboursement automatique ne sera émis.');
                  @endphp
                  <form method="POST" action="{{ route('entreprise.abonnements.cancel') }}" class="mt-3" data-proxima-confirm="{{ $cancelConfirm }}" data-proxima-title="{{ __('Annuler l’abonnement') }}" data-proxima-confirm-label="{{ __('Annuler l’abonnement') }}" data-proxima-tone="danger">
                    @csrf
                    <button class="inline-flex w-full items-center justify-center gap-2 px-5 py-2.5 border border-error/30 text-error-dark text-sm font-bold rounded-xl hover:bg-error-light transition-colors">
                      <span class="material-symbols-outlined text-lg">cancel</span> {{ __('Annuler l’abonnement') }}
                    </button>
                  </form>
                @endif
              </div>
            </div>
          @empty
            <div class="md:col-span-2 lg:col-span-3 card-glow rounded-2xl p-10 text-center">
              <span class="material-symbols-outlined text-4xl text-outline mb-3">credit_card_off</span>
              <h3 class="font-bold text-primary mb-2">{{ __('Accès gratuit') }}</h3>
              <p class="text-sm text-on-surface-variant">{{ __('Aucun forfait payant n’est associé à ce compte. L’accès découverte permet d’évaluer la plateforme avant activation.') }}</p>
            </div>
          @endforelse
        </div>

        <div class="flex justify-center items-center gap-3">
          {{ $userAbonnements->withQueryString()->links('components.pagination.public-pagination') }}
        </div>
      </div>
    </section>
  </div>
@endsection

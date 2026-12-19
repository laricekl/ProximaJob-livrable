@extends('layouts.candidat')
@section('title', __('Mon abonnement'))
@section('content')
  <main class="flex-grow">

    <section class="py-12 px-4 md:px-10">
      <div class="max-w-5xl mx-auto">

        <a href="{{ route('user.home') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-outline hover:text-primary transition-colors mb-4">&larr; {{ __('Retour au tableau de bord') }}</a>
        <div class="mb-8">
          <p class="text-xs font-black uppercase tracking-[0.18em] text-secondary-container">{{ __('Abonnement') }}</p>
          <h1 class="mt-2 text-3xl font-bold font-serif text-primary">{{ __('Mon abonnement') }}</h1>
        </div>

        @if ($userAbonnement)
          {{-- Abonnement actif --}}
          <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
              <div class="card-glow rounded-2xl overflow-hidden border-l-4 border-l-secondary-container">
                <div class="p-6 md:p-8">
                  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                    <div>
                      <span class="inline-flex px-3 py-1 {{ $userAbonnement->status_color }} text-2xs font-black uppercase tracking-widest rounded-full">{{ __($userAbonnement->effective_status) }}</span>
                      <h2 class="mt-2 text-xl font-bold text-primary">{{ __($userAbonnement->abonnement->nom ?? 'Abonnement') }}</h2>
                    </div>
                    <div class="text-right">
                      <p class="text-3xl font-bold text-primary">{{ number_format($userAbonnement->abonnement->montant ?? 0, 2, ',', ' ') }} $</p>
                      <p class="text-xs text-outline">/{{ $userAbonnement->abonnement->duree ?? 30 }} {{ __('jours') }}</p>
                    </div>
                  </div>

                  <div class="grid grid-cols-2 gap-4 p-4 rounded-xl bg-surface-container-low/50">
                    <div>
                      <p class="text-2xs font-bold uppercase tracking-wide text-outline">{{ __('Début') }}</p>
                      <p class="text-sm font-semibold text-primary">{{ $userAbonnement->date_debut ? $userAbonnement->date_debut->translatedFormat('d M Y') : '—' }}</p>
                    </div>
                    <div>
                      <p class="text-2xs font-bold uppercase tracking-wide text-outline">{{ __('Expiration') }}</p>
                      <p class="text-sm font-semibold text-primary">{{ $userAbonnement->date_fin ? \Carbon\Carbon::parse($userAbonnement->date_fin)->translatedFormat('d M Y') : '—' }}</p>
                    </div>
                    <div>
                      <p class="text-2xs font-bold uppercase tracking-wide text-outline">{{ __('Jours restants') }}</p>
                      @php
                        $joursRestants = $userAbonnement->date_fin ? (int) ceil(now()->diffInDays($userAbonnement->date_fin, false)) : null;
                      @endphp
                      <p class="text-sm font-semibold {{ $joursRestants !== null && $joursRestants < 0 ? 'text-error-dark'  : ($joursRestants !== null && $joursRestants <= 7 ? 'text-warning' : 'text-primary') }}">
                        @if ($joursRestants === null) —
                        @elseif ($joursRestants < 0) {{ __('Expiré depuis') }} {{ abs($joursRestants) }} {{ __('jours') }}
                        @else {{ $joursRestants }} {{ __('jours') }}
                        @endif
                      </p>
                    </div>
                    <div>
                      <p class="text-2xs font-bold uppercase tracking-wide text-outline">{{ __('Statut') }}</p>
                      <p class="text-sm font-semibold {{ $userAbonnement->effective_status === 'Actif' ? 'text-success' : 'text-error-dark' }}">{{ __($userAbonnement->effective_status) }}</p>
                    </div>
                  </div>

                  <div class="mt-6 flex flex-wrap gap-3">
                    <a href="{{ route('plan.abonnement') }}" class="inline-flex items-center gap-2 px-5 py-2.5 bg-secondary-container text-white text-sm font-bold rounded-xl hover:bg-secondary transition-colors">
                      <span class="material-symbols-outlined text-lg">upgrade</span> {{ __('Changer de plan') }}
                    </a>
                    @if ($userAbonnement->effective_status === 'En attente' && (float) ($userAbonnement->abonnement->montant ?? 0) > 0)
                      <form method="POST" action="{{ route('paiement.checkout', $userAbonnement) }}">
                        @csrf
                        <button class="inline-flex items-center gap-2 px-5 py-2.5 bg-secondary-container text-white text-sm font-bold rounded-xl hover:bg-secondary transition-colors">
                          <span class="material-symbols-outlined text-lg">payments</span> {{ __('Payer maintenant') }}
                        </button>
                      </form>
                    @endif
                    @if ($userAbonnement->effective_status === 'Annulé' && $userAbonnement->date_fin && $userAbonnement->date_fin->isFuture())
                      <p class="w-full text-sm text-on-surface-variant">{{ __('Abonnement annulé : il ne sera pas renouvelé. Votre accès reste actif jusqu’au') }} {{ $userAbonnement->date_fin->translatedFormat('d M Y') }}.</p>
                    @endif
                    @if (in_array($userAbonnement->effective_status, ['Actif', 'En attente'], true))
                      @php
                        $cancelConfirm = $userAbonnement->effective_status === 'Actif'
                          ? __('Annuler cet abonnement ? Il ne sera pas renouvelé et aucun remboursement automatique ne sera émis. Votre accès restera actif jusqu’au').' '.optional($userAbonnement->date_fin)->translatedFormat('d M Y').'.'
                          : __('Annuler cette demande d’abonnement ? Elle n’a pas encore été activée et aucun remboursement automatique ne sera émis.');
                      @endphp
                      <form method="POST" action="{{ route('abonnements.cancel') }}" data-proxima-confirm="{{ $cancelConfirm }}" data-proxima-title="{{ __('Annuler l’abonnement') }}" data-proxima-confirm-label="{{ __('Annuler l’abonnement') }}" data-proxima-tone="danger">
                        @csrf
                        <button class="inline-flex items-center gap-2 px-5 py-2.5 border border-error/30 text-error-dark text-sm font-bold rounded-xl hover:bg-error-light transition-colors">
                          <span class="material-symbols-outlined text-lg">cancel</span> {{ __('Annuler l’abonnement') }}
                        </button>
                      </form>
                    @endif
                    @if ($userAbonnement->status !== 'En attente')
                      <a href="{{ route('paiement.recu', $userAbonnement) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-5 py-2.5 border border-outline-variant/30 text-primary text-sm font-bold rounded-xl hover:bg-surface-container-low transition-colors">
                        <span class="material-symbols-outlined text-lg">receipt_long</span> {{ __('Voir le reçu') }}
                      </a>
                    @endif
                  </div>
                </div>
              </div>
            </div>

            <div class="space-y-4">
              <div class="card-glow rounded-2xl p-6">
                <h3 class="text-sm font-bold text-primary mb-4 flex items-center gap-2">
                  <span class="material-symbols-outlined text-secondary-container text-lg">star</span> {{ __('Avantages du forfait') }}
                </h3>
                <ul class="space-y-3">
                  <li class="flex items-center gap-2 text-sm text-on-surface-variant">
                    <span class="material-symbols-outlined text-success text-base">check_circle</span> {{ __('CV personnalisés par IA') }}
                  </li>
                  <li class="flex items-center gap-2 text-sm text-on-surface-variant">
                    <span class="material-symbols-outlined text-success text-base">check_circle</span> {{ __('Matching automatique') }}
                  </li>
                  <li class="flex items-center gap-2 text-sm text-on-surface-variant">
                    <span class="material-symbols-outlined text-success text-base">check_circle</span> {{ __('Candidatures gratuites') }}
                  </li>
                  <li class="flex items-center gap-2 text-sm text-on-surface-variant">
                    <span class="material-symbols-outlined text-success text-base">check_circle</span> {{ __('Suivi de vos candidatures') }}
                  </li>
                  <li class="flex items-center gap-2 text-sm text-on-surface-variant">
                    <span class="material-symbols-outlined text-success text-base">check_circle</span> {{ __('Score de compatibilité') }}
                  </li>
                </ul>
              </div>

              <div class="rounded-2xl bg-gradient-to-br from-secondary-container/10 to-secondary-container/5 p-6">
                <p class="text-xs font-semibold text-secondary-container mb-2">{{ __("Besoin d'aide ?") }}</p>
                <p class="text-sm text-on-surface-variant mb-3">{{ __('Notre équipe est disponible pour vos questions.') }}</p>
                <a href="{{ route('contact') }}" class="text-sm font-bold text-secondary-container hover:underline">{{ __('Contacter le support →') }}</a>
              </div>
            </div>
          </div>
        @else
          {{-- Aucun abonnement actif --}}
          <div class="card-glow rounded-2xl overflow-hidden">
            <div class="p-8 md:p-12 text-center">
              <div class="w-16 h-16 mx-auto rounded-2xl bg-surface-container-low flex items-center justify-center mb-5">
                <span class="material-symbols-outlined text-3xl text-outline">workspace_premium</span>
              </div>
              <h2 class="text-xl font-bold font-serif text-primary mb-2">{{ __('Votre compte candidat est gratuit') }}</h2>
              <p class="text-on-surface-variant max-w-md mx-auto mb-6">{{ __('Aucun forfait payant candidat n’est offert : créez votre profil, consultez les offres et postulez gratuitement.') }}</p>
              <a href="{{ route('offres') }}" class="inline-flex items-center gap-2 px-6 py-3 bg-secondary-container text-white text-sm font-bold rounded-xl hover:bg-secondary transition-colors shadow-lg shadow-secondary-container/20">
                <span class="material-symbols-outlined text-lg">work</span> {{ __('Découvrir les offres') }}
              </a>
            </div>
          </div>

          <div class="mt-8 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl bg-white border border-outline-variant/10 p-5 text-center">
              <span class="material-symbols-outlined text-2xl text-secondary-container mb-2">auto_awesome</span>
              <p class="text-sm font-semibold text-primary">{{ __('CV personnalisés') }}</p>
              <p class="text-xs text-on-surface-variant mt-1">{{ __('Générés par IA pour chaque offre') }}</p>
            </div>
            <div class="rounded-xl bg-white border border-outline-variant/10 p-5 text-center">
              <span class="material-symbols-outlined text-2xl text-secondary-container mb-2">psychology</span>
              <p class="text-sm font-semibold text-primary">{{ __('Score de compatibilité') }}</p>
              <p class="text-xs text-on-surface-variant mt-1">{{ __('Trouvez les offres faites pour vous') }}</p>
            </div>
            <div class="rounded-xl bg-white border border-outline-variant/10 p-5 text-center">
              <span class="material-symbols-outlined text-2xl text-secondary-container mb-2">support_agent</span>
              <p class="text-sm font-semibold text-primary">{{ __('Suivi de vos candidatures') }}</p>
              <p class="text-xs text-on-surface-variant mt-1">{{ __('Retrouvez le statut de chaque candidature envoyée') }}</p>
            </div>
          </div>
        @endif

      </div>
    </section>

  </main>
@endsection

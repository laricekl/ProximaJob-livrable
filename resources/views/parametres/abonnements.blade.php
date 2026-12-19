@extends('layouts.guest')
@section('title', __('Abonnements'))
@section('styles')
<style>
    .premium-card {
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .premium-card:hover {
      transform: translateY(-8px);
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
    }
    .faq-answer { display: none; }
    .faq-item.active .faq-answer { display: block; }
    .faq-item.active .faq-icon { transform: rotate(45deg); }
    @media (max-width: 767px) {
      main { }
      section.py-24 { padding: 2rem 1rem !important; }
      .text-5xl { font-size: 1.75rem !important; }
      .text-white\/70.text-lg { font-size: 0.8rem; }
      section.py-20 { padding: 1.5rem 1rem !important; }
      .text-3xl { font-size: 1.35rem !important; }
      .premium-card { padding: 14px !important; border-radius: 12px; }
      .premium-card .w-16.h-16 { width: 36px; height: 36px; border-radius: 8px; margin-bottom: 8px; }
      .premium-card .text-3xl { font-size: 20px; }
      .premium-card h3 { font-size: 15px; margin-bottom: 2px; }
      .premium-card .text-sm.leading-relaxed { font-size: 11px; }
      .pricing-mobile { gap: 10px; }
      .pricing-mobile .card-3d-parent { height: auto !important; filter: none; }
      .pricing-mobile .card-3d-inner { border-radius: 20px; box-shadow: 0 4px 16px rgba(0,0,0,0.06); }
      .pricing-mobile .card-3d-logo, .pricing-mobile .card-3d-glass { display: none; }
      .pricing-mobile .card-3d-content { padding: 18px !important; }
      .pricing-mobile .card-3d-content .text-4xl { font-size: 1.75rem !important; }
      .pricing-mobile .card-3d-content .text-lg { font-size: 0.9rem !important; }
      .pricing-mobile .card-3d-content ul.mt-4 { margin-top: 8px; gap: 4px; }
      .pricing-mobile .card-3d-content ul li { font-size: 10px; gap: 6px; }
      .pricing-mobile .card-3d-content a.mt-5 { margin-top: 10px; padding: 8px 0; font-size: 12px; }
      .pricing-mobile .absolute.-top-3 { top: -8px; font-size: 9px; padding: 2px 10px; }
      .pricing-mobile .text-center.text-sm.mt-8 { font-size: 10px; margin-top: 12px; }
      .faq-item .faq-question { padding: 12px !important; }
      .faq-item .faq-question span { font-size: 11px; }
      .faq-item .faq-answer { padding: 0 12px 12px 46px !important; font-size: 11px; }
      .faq-item .w-8.h-8 { width: 26px; height: 26px; font-size: 10px; }
      .faq-question .gap-4 { gap: 8px; }
      section .mb-16 { margin-bottom: 1.25rem; }
      footer nav.gap-4 { gap: 12px; }
      footer .text-\[9px\] { font-size: 8px; }
      footer .text-\[8px\] { font-size: 7px; }
      footer .text-\[10px\] { font-size: 9px; }
    }
</style>
@endsection
@section('content')
  <main class="flex-grow" style="background: linear-gradient(180deg, rgba(176, 177, 192, 0.22) 0%, rgba(240, 242, 245, 0.36) 100%), radial-gradient(at 10% 8%, rgba(235, 132, 60, 0.055) 0, transparent 38%), radial-gradient(at 90% 88%, rgba(36, 98, 183, 0.035) 0, transparent 40%), #f7f9fb;">

    <x-public-page-hero
      title="{{ __('Abonnements') }}"
      subtitle="{{ __('Candidats : gratuit. Employeurs : forfait Entreprise à 399 $ CAD par année, TPS et TVQ en sus.') }}"
    />

    <!-- Features -->
    <section class="py-20 px-4 md:px-10">
      <div class="max-w-6xl mx-auto">
        <h2 class="text-3xl md:text-4xl font-bold font-serif text-primary leading-tight text-center mb-4">{{ __('Pourquoi nous choisir ?') }}</h2>
        <p class="text-on-surface-variant text-center mb-16 max-w-2xl mx-auto">{{ __('Un service simple : gratuit pour les candidats, un forfait annuel clair pour les employeurs.') }}</p>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 md:gap-8">
          <div class="bg-white rounded-2xl p-8 shadow-md border border-white text-center premium-card">
            <div class="w-16 h-16 rounded-xl bg-primary-fixed flex items-center justify-center mx-auto mb-6">
              <span class="material-symbols-outlined text-3xl text-primary">trending_up</span>
            </div>
            <h3 class="font-bold text-xl text-primary mb-3">{{ __('Candidatures et suivi') }}</h3>
            <p class="text-on-surface-variant text-sm leading-relaxed">{{ __('Recevez et suivez les candidatures des candidats inscrits sur la plateforme, avec un score de compatibilité pour aider au tri.') }}</p>
          </div>
          <div class="bg-white rounded-2xl p-8 shadow-md border border-white text-center premium-card">
            <div class="w-16 h-16 rounded-xl bg-secondary-fixed flex items-center justify-center mx-auto mb-6">
              <span class="material-symbols-outlined text-3xl text-on-secondary-fixed-variant">workspace_premium</span>
            </div>
            <h3 class="font-bold text-xl text-primary mb-3">{{ __('Forfait Entreprise') }}</h3>
            <p class="text-on-surface-variant text-sm leading-relaxed">{{ __('399 $ CAD pour 365 jours, TPS et TVQ en sus, en paiement unique par Stripe et sans renouvellement automatique.') }}</p>
          </div>
          <div class="bg-white rounded-2xl p-8 shadow-md border border-white text-center premium-card">
            <div class="w-16 h-16 rounded-xl bg-tertiary-fixed flex items-center justify-center mx-auto mb-6">
              <span class="material-symbols-outlined text-3xl text-on-tertiary-fixed">support_agent</span>
            </div>
            <h3 class="font-bold text-xl text-primary mb-3">{{ __('Support') }}</h3>
            <p class="text-on-surface-variant text-sm leading-relaxed">{{ __('Écrivez-nous depuis la page Contact pour toute question sur votre compte ou votre forfait.') }}</p>
          </div>
        </div>
      </div>
    </section>

    <!-- Pricing · Cartes 3D dynamiques -->
    <section class="py-20 px-4 md:px-10 bg-white/55">
      <div class="max-w-5xl mx-auto">
        <h2 class="text-3xl md:text-4xl font-bold font-serif text-primary leading-tight text-center mb-4">{{ __('Choisissez votre forfait') }}</h2>
        <p class="text-on-surface-variant text-center mb-16 max-w-2xl mx-auto">{{ __('Découvrez nos offres adaptées à vos besoins') }}</p>

        <div class="pricing-mobile grid grid-cols-1 md:grid-cols-{{ min(count($abonnements), 3) }} gap-3 md:gap-6">

          @foreach ($abonnements as $abo)
            @php
              $gradients = [
                'default' => 'linear-gradient(135deg, #f5f0eb, #e8e0d5)',
                'orange'  => 'linear-gradient(135deg, #fff5eb, #f5e0cc)',
                'blue'    => 'linear-gradient(135deg, #f0f4ff, #dce6f5)',
                'vert'    => 'linear-gradient(135deg, #edf7f0, #d0e8d5)',
                'violet'  => 'linear-gradient(135deg, #f5f0ff, #e5dcf5)',
              ];
              $gradient = $gradients[$abo->couleur] ?? $gradients['default'];
              $isPopular = !empty($abo->populaire);
              $fonctionnalites = $abo->fonctionnalites()->orderBy('ordre')->get();
              $isFree = (float) $abo->montant === 0.0;
            @endphp
            <div class="card-3d-parent">
              <div class="card-3d-inner" style="--card-grad: {{ $gradient }};">
                <div class="card-3d-logo" aria-hidden="true">
                  <span class="card-3d-orbit card-3d-orbit--1" @if($isPopular) style="background: rgba(255,255,255,0.35);" @endif></span>
                  <span class="card-3d-orbit card-3d-orbit--2" @if($isPopular) style="background: rgba(255,255,255,0.45);" @endif></span>
                  <span class="card-3d-orbit card-3d-orbit--3" @if($isPopular) style="background: rgba(255,255,255,0.58);" @endif></span>
                </div>
                <div class="card-3d-glass"></div>
                @if ($isPopular)
                  <span class="absolute -top-3 left-1/2 -translate-x-1/2 z-20 px-4 py-1 rounded-full text-xs font-bold text-white bg-secondary-container shadow-lg">{{ __('Recommandé') }}</span>
                @endif
                <div class="card-3d-content text-center">
                  <p class="text-xs font-bold {{ $isPopular ? 'text-secondary-container' : 'text-outline' }} uppercase tracking-wide mb-1">{{ __($abo->nom) }}</p>
                  <p class="text-4xl font-bold text-primary">
                    @if ($isFree)
                      0
                    @else
                      {{ rtrim(rtrim(number_format((float) $abo->montant, 2, ',', ' '), '0'), ',') }}
                    @endif
                    <span class="text-lg text-outline">$</span>
                  </p>
                  <p class="text-xs text-outline mt-1">/{{ $abo->duree }} {{ __('jour(s)') }}</p>
                  @unless ($isFree)
                    <p class="text-2xs text-outline mt-1">{{ __('TPS et TVQ en sus. Paiement unique, sans renouvellement automatique.') }}</p>
                  @endunless
                  <ul class="mt-4 space-y-2 text-xs text-outline text-left">
                    @foreach ($fonctionnalites as $fct)
                      <li class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-sm {{ $fct->actif ? 'text-secondary-container' : 'text-outline-variant' }}">
                          {{ $fct->actif ? 'check' : 'close' }}
                        </span>
                        {{ __($fct->nom) }}
                      </li>
                    @endforeach
                  </ul>
                  @if ($isFree)
                    <a href="{{ route('register') }}" class="block mt-5 w-full py-2.5 rounded-full text-sm font-semibold border border-outline-variant/40 text-primary hover:bg-black/5 transition-colors text-center">{{ __('Commencer') }}</a>
                  @elseif ($isPopular)
                    <a href="{{ route('register') }}" class="block mt-5 w-full py-2.5 rounded-full text-sm font-semibold text-white shadow-lg transition-all duration-300 hover:shadow-xl text-center" style="background: rgba(var(--pj-accent-rgb),0.88);">{{ __('Créer mon compte') }}</a>
                  @else
                    <a href="{{ route('contact') }}" class="block mt-5 w-full py-2.5 rounded-full text-sm font-semibold text-white bg-primary-container hover:bg-primary-container/90 transition-colors shadow-lg text-center">{{ __('Contacter') }}</a>
                  @endif
                </div>
              </div>
            </div>
          @endforeach

        </div>

        <p class="text-center text-sm text-outline mt-8">{{ __('Le forfait Entreprise est activé automatiquement dès la confirmation du paiement par Stripe. Aucun renouvellement automatique : à l’échéance, vous choisissez de racheter ou non.') }}</p>
      </div>
    </section>

    <!-- FAQ -->
    <section class="py-20 px-4 md:px-10">
      <div class="max-w-3xl mx-auto">
        <h2 class="text-3xl md:text-4xl font-bold font-serif text-primary leading-tight text-center mb-16">FAQ</h2>
        <div class="space-y-4">
          <div class="faq-item bg-white rounded-2xl border border-white shadow-md overflow-hidden">
            <button class="faq-question w-full flex items-center justify-between p-6 text-left font-semibold text-primary hover:bg-surface-container-low/50 transition-colors">
              <div class="flex items-center gap-4">
                <span class="w-8 h-8 rounded-full bg-secondary-container text-white flex items-center justify-center text-xs font-bold flex-shrink-0">01</span>
                <span>{{ __('Comment fonctionne le forfait Entreprise ?') }}</span>
              </div>
              <span class="faq-icon w-8 h-8 rounded-full bg-surface-container flex items-center justify-center transition-transform flex-shrink-0">
                <span class="material-symbols-outlined text-sm">add</span>
              </span>
            </button>
            <div class="faq-answer px-6 pb-6 pl-20 text-on-surface-variant text-sm leading-relaxed">
              {{ __('Le forfait Entreprise coûte 399 $ CAD pour 365 jours, TPS et TVQ en sus, en paiement unique par Stripe et sans renouvellement automatique. Il permet notamment de publier des offres et de suivre les candidatures reçues. Les candidats, eux, utilisent la plateforme gratuitement.') }}
            </div>
          </div>
          <div class="faq-item bg-white rounded-2xl border border-white shadow-md overflow-hidden">
            <button class="faq-question w-full flex items-center justify-between p-6 text-left font-semibold text-primary hover:bg-surface-container-low/50 transition-colors">
              <div class="flex items-center gap-4">
                <span class="w-8 h-8 rounded-full bg-secondary-container text-white flex items-center justify-center text-xs font-bold flex-shrink-0">02</span>
                <span>{{ __('Puis-je annuler à tout moment ?') }}</span>
              </div>
              <span class="faq-icon w-8 h-8 rounded-full bg-surface-container flex items-center justify-center transition-transform flex-shrink-0">
                <span class="material-symbols-outlined text-sm">add</span>
              </span>
            </button>
            <div class="faq-answer px-6 pb-6 pl-20 text-on-surface-variant text-sm leading-relaxed">
              {{ __('Oui, vous pouvez annuler votre forfait à tout moment depuis votre compte. L’accès demeure actif jusqu’au terme des 365 jours déjà payés, sans remboursement automatique. Les cas de remboursement (erreur de facturation, service non fourni) sont décrits dans la politique de remboursement.') }}
            </div>
          </div>
          <div class="faq-item bg-white rounded-2xl border border-white shadow-md overflow-hidden">
            <button class="faq-question w-full flex items-center justify-between p-6 text-left font-semibold text-primary hover:bg-surface-container-low/50 transition-colors">
              <div class="flex items-center gap-4">
                <span class="w-8 h-8 rounded-full bg-secondary-container text-white flex items-center justify-center text-xs font-bold flex-shrink-0">03</span>
                <span>{{ __('Comment activer un forfait payant ?') }}</span>
              </div>
              <span class="faq-icon w-8 h-8 rounded-full bg-surface-container flex items-center justify-center transition-transform flex-shrink-0">
                <span class="material-symbols-outlined text-sm">add</span>
              </span>
            </button>
            <div class="faq-answer px-6 pb-6 pl-20 text-on-surface-variant text-sm leading-relaxed">
              {{ __('Depuis votre espace entreprise, demandez le forfait Entreprise, puis payez en ligne par Stripe depuis votre espace d’abonnement. L’activation est automatique dès la confirmation du paiement, pour 365 jours.') }}
            </div>
          </div>
          <div class="faq-item bg-white rounded-2xl border border-white shadow-md overflow-hidden">
            <button class="faq-question w-full flex items-center justify-between p-6 text-left font-semibold text-primary hover:bg-surface-container-low/50 transition-colors">
              <div class="flex items-center gap-4">
                <span class="w-8 h-8 rounded-full bg-secondary-container text-white flex items-center justify-center text-xs font-bold flex-shrink-0">04</span>
                <span>{{ __('Quand les fonctionnalités deviennent-elles accessibles ?') }}</span>
              </div>
              <span class="faq-icon w-8 h-8 rounded-full bg-surface-container flex items-center justify-center transition-transform flex-shrink-0">
                <span class="material-symbols-outlined text-sm">add</span>
              </span>
            </button>
            <div class="faq-answer px-6 pb-6 pl-20 text-on-surface-variant text-sm leading-relaxed">
              {{ __('Les fonctionnalités du forfait deviennent accessibles dès que son statut passe à « Actif ». La date de début et la date d’expiration sont alors visibles dans votre espace.') }}
            </div>
          </div>
          <div class="faq-item bg-white rounded-2xl border border-white shadow-md overflow-hidden">
            <button class="faq-question w-full flex items-center justify-between p-6 text-left font-semibold text-primary hover:bg-surface-container-low/50 transition-colors">
              <div class="flex items-center gap-4">
                <span class="w-8 h-8 rounded-full bg-secondary-container text-white flex items-center justify-center text-xs font-bold flex-shrink-0">05</span>
                <span>{{ __('Le compte candidat est-il vraiment gratuit ?') }}</span>
              </div>
              <span class="faq-icon w-8 h-8 rounded-full bg-surface-container flex items-center justify-center transition-transform flex-shrink-0">
                <span class="material-symbols-outlined text-sm">add</span>
              </span>
            </button>
            <div class="faq-answer px-6 pb-6 pl-20 text-on-surface-variant text-sm leading-relaxed">
              {{ __('Oui. Les candidats créent leur compte et leur profil, consultent les offres et envoient leurs candidatures gratuitement. Aucun forfait payant candidat n’est offert.') }}
            </div>
          </div>
        </div>
      </div>
    </section>

  </main>
@endsection
@section('scripts')
  <script>
    document.querySelectorAll('.faq-question').forEach(btn => {
      btn.addEventListener('click', () => {
        const item = btn.closest('.faq-item');
        const isActive = item.classList.contains('active');
        document.querySelectorAll('.faq-item').forEach(i => i.classList.remove('active'));
        if (!isActive) item.classList.add('active');
      });
    });
  </script>
@endsection

@extends('layouts.guest')
@section('title', __('Cookies'))
@section('content')
  <main class="flex-grow pt-32">
    <x-public-page-hero
      title="{{ __('Politique cookies') }}"
      subtitle="{{ __('Dernière mise à jour : 18 décembre 2026') }}"
    />

    <section class="py-16 md:py-20 px-4 md:px-10 bg-surface-container-lowest">
      <div class="max-w-3xl mx-auto">
        <div class="prose prose-lg max-w-none space-y-8 text-on-surface-variant leading-relaxed">
          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('1. Pourquoi nous utilisons des cookies') }}</h2>
            <p>{{ __('MatchJuste utilise des cookies et technologies similaires pour faire fonctionner le site, protéger les comptes et mémoriser vos choix. Les catégories réellement utilisées sont les cookies essentiels et, si vous y consentez, les cookies de préférences. Aucun outil de mesure d’audience (analytics) ni de marketing n’est actuellement actif sur le site : ces catégories figurent au panneau de consentement à titre prévisionnel et ne seront activées, le cas échéant, qu’après votre consentement et une mise à jour de la présente politique nommant les outils concernés.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('2. Cookies essentiels') }}</h2>
            <p>{{ __('Ils permettent de maintenir votre session de connexion, de protéger les formulaires contre les attaques (jeton CSRF), de conserver l’état de connexion, d’assurer la sécurité et de mémoriser votre choix de consentement aux cookies. Ils sont indispensables au service demandé et ne peuvent pas être désactivés depuis le panneau de consentement. Les cookies de session expirent à la fermeture du navigateur ou après une courte période d’inactivité.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('3. Cookies de préférences') }}</h2>
            <p>{{ __('Si vous y consentez, ils mémorisent des réglages de confort ou d’affichage non essentiels au fonctionnement strict du site, comme la langue ou certaines préférences d’interface. Ils sont désactivés par défaut et ne sont déposés qu’après votre accord.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('4. Mesure d’audience et marketing : non actifs actuellement') }}</h2>
            <p>{{ __('À la date de mise à jour ci-dessus, aucun cookie de mesure d’audience, aucun pixel publicitaire et aucun outil de reciblage (retargeting) n’est chargé sur MatchJuste, même si vous acceptez ces catégories au panneau de consentement. Si de tels outils sont ajoutés un jour, ils ne seront activés qu’avec votre consentement préalable, et la présente politique sera mise à jour pour nommer chaque outil, sa finalité et sa durée.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('5. Durée de conservation de votre choix') }}</h2>
            <p>{{ __('Votre choix de consentement est conservé 6 mois (180 jours) dans un cookie essentiel, afin d’éviter de vous redemander votre décision à chaque visite. À l’échéance, le bandeau vous est présenté de nouveau. Vous pouvez modifier ou retirer votre choix en tout temps avant l’échéance, aussi facilement que vous l’avez donné.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('6. Modifier vos préférences') }}</h2>
            <p>{{ __('Vous pouvez à tout moment rouvrir le panneau « Gérer les cookies » affiché sur le site, y compris sur mobile, pour changer ou retirer vos choix. Vous pouvez aussi supprimer ou bloquer les cookies depuis les réglages de votre navigateur; bloquer les cookies essentiels peut empêcher la connexion à votre compte.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('7. Complément d’information') }}</h2>
            <p>{{ __('Pour en savoir plus sur le traitement de vos renseignements personnels, vos droits et la personne responsable, consultez notre politique de confidentialité.') }}</p>
            <p>{{ __('Voir aussi :') }} <a href="{{ route('policy') }}" class="text-secondary-container font-semibold hover:underline">{{ __('politique de confidentialité') }}</a>.</p>
          </div>

        </div>
      </div>
    </section>
  </main>
@endsection

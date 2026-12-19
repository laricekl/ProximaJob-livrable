@extends('layouts.candidat')
@section('title', __('Mes consentements'))
@section('content')
  <main class="flex-grow">
    <section class="py-12 px-4 md:px-10">
      <div class="max-w-3xl mx-auto">
        <a href="{{ route('user.profil-public') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-outline hover:text-primary transition-colors mb-4">&larr; {{ __('Retour à mon profil') }}</a>
        <div class="mb-8">
          <p class="text-xs font-black uppercase tracking-[0.18em] text-secondary-container">{{ __('Vie privée') }}</p>
          <h1 class="mt-2 text-3xl font-bold font-serif text-primary">{{ __('Mes consentements') }}</h1>
          <p class="mt-2 text-sm text-on-surface-variant">{{ __('Chaque option est désactivée par défaut et se retire en tout temps, avec effet immédiat. Aucune n’est requise pour utiliser MatchJuste et postuler vous-même.') }}</p>
        </div>

        @if (session('success'))
          <div class="mb-6 rounded-2xl border border-success-light bg-success-light px-4 py-3 text-sm font-semibold text-success-deep" role="status">{{ session('success') }}</div>
        @endif

        <form method="POST" action="{{ route('user.consentements.update') }}" class="space-y-4">
          @csrf

          <div class="card-glow rounded-2xl p-6">
            <label for="newsletter" class="flex items-start gap-3 cursor-pointer">
              <input type="checkbox" id="newsletter" name="newsletter" value="1" @checked($user->newsletter_consent_at) class="mt-0.5 rounded border-outline-variant/50 text-secondary-container focus:ring-secondary-container/30" />
              <span>
                <span class="block text-sm font-bold text-primary">{{ __('Infolettre') }}</span>
                <span class="block text-sm text-on-surface-variant mt-1">{{ __('Recevoir nos actualités et offres par courriel. Chaque courriel contient un lien de désinscription.') }}</span>
                @if ($user->newsletter_consent_at)
                  <span class="block text-xs text-outline mt-1">{{ __('Consenti le') }} {{ $user->newsletter_consent_at->translatedFormat('d M Y') }}</span>
                @endif
              </span>
            </label>
          </div>

          <div class="card-glow rounded-2xl p-6">
            <label for="auto_matching" class="flex items-start gap-3 cursor-pointer">
              <input type="checkbox" id="auto_matching" name="auto_matching" value="1" @checked($user->auto_matching_consent_at) class="mt-0.5 rounded border-outline-variant/50 text-secondary-container focus:ring-secondary-container/30" />
              <span>
                <span class="block text-sm font-bold text-primary">{{ __('Matching automatique') }}</span>
                <span class="block text-sm text-on-surface-variant mt-1">{{ __('Autoriser MatchJuste à proposer automatiquement votre profil (CV et lettre) aux entreprises pour les offres compatibles, sans action de votre part à chaque fois. Vous êtes avisé de chaque candidature automatique et pouvez la consulter. Sans cette option, aucune candidature automatique n’est créée.') }}</span>
                @if ($user->auto_matching_consent_at)
                  <span class="block text-xs text-outline mt-1">{{ __('Consenti le') }} {{ $user->auto_matching_consent_at->translatedFormat('d M Y') }}</span>
                @endif
              </span>
            </label>
          </div>

          <div class="card-glow rounded-2xl p-6">
            <label for="ai_processing" class="flex items-start gap-3 cursor-pointer">
              <input type="checkbox" id="ai_processing" name="ai_processing" value="1" @checked($user->ai_processing_consent_at) class="mt-0.5 rounded border-outline-variant/50 text-secondary-container focus:ring-secondary-container/30" />
              <span>
                <span class="block text-sm font-bold text-primary">{{ __('Traitement par intelligence artificielle') }}</span>
                <span class="block text-sm text-on-surface-variant mt-1">{{ __('Autoriser l’envoi du contenu de votre CV à nos fournisseurs d’IA (DeepSeek, Gemini) pour l’import de CV et la génération de CV et lettres personnalisés. Ces fournisseurs peuvent traiter vos renseignements à l’extérieur du Québec. Sans cette option, aucun contenu n’est envoyé à un fournisseur d’IA : l’import et la génération utilisent seulement le traitement local, moins complet.') }}</span>
                @if ($user->ai_processing_consent_at)
                  <span class="block text-xs text-outline mt-1">{{ __('Consenti le') }} {{ $user->ai_processing_consent_at->translatedFormat('d M Y') }}</span>
                @endif
              </span>
            </label>
          </div>

          <button type="submit" class="w-full sm:w-auto px-6 py-3.5 bg-secondary-container text-white font-bold rounded-xl hover:bg-secondary transition-all shadow-lg shadow-secondary-container/20">
            {{ __('Enregistrer mes consentements') }}
          </button>
        </form>
      </div>
    </section>
  </main>
@endsection

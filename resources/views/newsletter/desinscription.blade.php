@extends('layouts.guest')
@section('title', __('Désinscription de l’infolettre'))
@section('content')
  <main class="flex-grow flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-lg card-glow rounded-[2rem] p-8 md:p-10 text-center">
      <h1 class="text-2xl font-bold font-serif text-primary mb-3">{{ __('Se désinscrire de l’infolettre') }}</h1>
      <p class="text-sm text-on-surface-variant mb-6">
        {{ __('Confirmez le retrait de') }} <strong>{{ $user->email }}</strong> {{ __('de l’infolettre MatchJuste. Le retrait est immédiat : vous ne recevrez plus nos courriels d’actualités et d’offres. Les courriels liés à votre compte (vérification, candidatures, abonnement) ne sont pas concernés.') }}
      </p>
      <form method="POST" action="{{ request()->fullUrl() }}">
        @csrf
        <button type="submit" class="w-full py-3.5 bg-secondary-container text-white font-bold rounded-xl hover:bg-secondary transition-all shadow-lg shadow-secondary-container/20">
          {{ __('Confirmer la désinscription') }}
        </button>
      </form>
    </div>
  </main>
@endsection

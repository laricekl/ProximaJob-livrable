@extends('layouts.guest')
@section('title', __('Désinscription confirmée'))
@section('content')
  <main class="flex-grow flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-lg card-glow rounded-[2rem] p-8 md:p-10 text-center">
      <h1 class="text-2xl font-bold font-serif text-primary mb-3">{{ __('Désinscription confirmée') }}</h1>
      <p class="text-sm text-on-surface-variant">
        {{ __('Vous êtes désinscrit de l’infolettre MatchJuste, avec effet immédiat. Vous pouvez vous réinscrire en tout temps depuis vos consentements, dans votre compte candidat.') }}
      </p>
    </div>
  </main>
@endsection

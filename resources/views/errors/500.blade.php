@extends('layouts.guest')

@section('title', __('Erreur serveur'))

@section('content')
  <main class="min-h-[70vh] px-4 py-16 flex items-center justify-center">
    <section class="card-glow w-full max-w-xl rounded-3xl p-8 text-center md:p-12" aria-labelledby="error-title">
      <p class="text-xs font-black uppercase tracking-[0.2em] text-secondary-container">{{ __('Erreur 500') }}</p>
      <h1 id="error-title" class="mt-3 text-3xl font-bold font-serif text-primary">{{ __('Une erreur est survenue') }}</h1>
      <p class="mx-auto mt-4 max-w-md text-sm leading-relaxed text-on-surface-variant">
        {{ __('Le problème a été enregistré. Veuillez réessayer dans quelques instants.') }}
      </p>
      <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
        <a href="{{ url('/') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-secondary-container px-5 py-2.5 text-sm font-bold text-white hover:bg-secondary">
          {{ __('Retour à l’accueil') }}
        </a>
      </div>
    </section>
  </main>
@endsection

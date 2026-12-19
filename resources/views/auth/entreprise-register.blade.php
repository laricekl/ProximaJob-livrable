@extends('layouts.guest')
@section('title', __('Inscription entreprise'))
@section('content')
  <main class="flex-grow flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-lg">

      <div class="card-glow rounded-[2rem] p-8 md:p-10">

        <div class="text-center mb-8">
          <h1 class="text-3xl font-bold font-serif text-primary mb-2">{{ __('Créer un compte entreprise') }}</h1>
          <p class="text-on-surface-variant text-sm">{{ __('Créez votre profil. Après confirmation de votre courriel, notre équipe validera l’entreprise.') }}</p>
        </div>

        <!-- Switch Rôle -->
        <div class="flex bg-surface-container rounded-xl p-1.5 mb-8">
          <a href="{{ route('register') }}" class="flex-1 py-3 px-4 rounded-lg text-sm font-semibold transition-all duration-300 text-on-surface-variant hover:text-primary text-center">{{ __('Chercheur d\'emploi') }}</a>
          <span class="flex-1 py-3 px-4 rounded-lg text-sm font-semibold transition-all duration-300 bg-white text-primary shadow-sm text-center">{{ __('Entreprise') }}</span>
        </div>

        <form class="space-y-5" action="{{ route('register.entreprise') }}" method="POST" enctype="multipart/form-data">
          @csrf

          @if ($errors->any())
            <div class="rounded-2xl border border-error-light bg-error-light px-5 py-4 text-sm text-error-dark">
              <p class="font-bold mb-1">{{ __('Veuillez corriger les erreurs suivantes :') }}</p>
              <p>{{ $errors->first() }}</p>
            </div>
          @endif
          <!-- Section: Info responsable -->
          <div class="pb-4 border-b border-outline-variant/20">
            <h3 class="font-bold text-primary text-sm flex items-center gap-2 mb-5">
              <span class="material-symbols-outlined text-secondary-container text-lg">person</span>
              {{ __('Informations du responsable') }}
            </h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label for="name" class="block text-sm font-semibold text-primary mb-2">{{ __('Nom *') }}</label>
                <input type="text" id="name" value="{{ old('name') }}" name="name" placeholder="{{ __('Nom') }}" required
                  class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
              </div>
              <div>
                <label for="prenom" class="block text-sm font-semibold text-primary mb-2">{{ __('Prénom *') }}</label>
                <input type="text" id="prenom" name="prenom" value="{{ old('prenom') }}" placeholder="{{ __('Prénom') }}" required
                  class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
              </div>
            </div>

            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label for="email" class="block text-sm font-semibold text-primary mb-2">{{ __('Adresse e-mail *') }}</label>
                <input type="email" id="email" value="{{ old('email') }}" name="email" placeholder="{{ __('votre@email.com') }}" required
                  class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
              </div>
              <div>
                <label for="telephone" class="block text-sm font-semibold text-primary mb-2">{{ __('Téléphone *') }}</label>
                <input type="tel" id="telephone" required value="{{ old('telephone') }}" name="telephone" placeholder="+1 XX XX XX XX"
                  class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
              </div>
            </div>
          </div>

          <!-- Section: Info entreprise -->
          <div class="pb-4 border-b border-outline-variant/20">
            <h3 class="font-bold text-primary text-sm flex items-center gap-2 mb-5">
              <span class="material-symbols-outlined text-secondary-container text-lg">business</span>
              {{ __('Informations de l\'entreprise') }}
            </h3>

            <div>
              <label for="company_name" class="block text-sm font-semibold text-primary mb-2">{{ __('Nom de l\'entreprise *') }}</label>
              <input type="text" id="company_name" value="{{ old('company_name') }}" name="company_name" placeholder="{{ __('Nom de votre entreprise') }}" required
                class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
            </div>

            <div class="mt-4">
              <label for="description" class="block text-sm font-semibold text-primary mb-2">{{ __('Description de l\'entreprise') }}</label>
              <textarea id="description" name="description" rows="3" placeholder="{{ __('Décrivez votre entreprise, votre mission, ce qui vous rend unique...') }}"
                class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline resize-none">{{ old('description') }}</textarea>
            </div>

            <div class="mt-4">
              <div>
                <label for="neq" class="block text-sm font-semibold text-primary mb-2">NEQ *</label>
                <input type="text" id="neq" value="{{ old('neq') }}" name="neq" placeholder="{{ __('N° NEQ') }}" required
                  class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
              </div>
            </div>

            <div class="mt-4">
              <label for="adresse" class="block text-sm font-semibold text-primary mb-2">{{ __('Adresse *') }}</label>
              <input type="text" id="adresse" required value="{{ old('adresse') }}" name="adresse" placeholder="{{ __('Adresse de l\'entreprise') }}"
                class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
            </div>

          </div>

          <!-- Section: Sécurité -->
          <div>
            <h3 class="font-bold text-primary text-sm flex items-center gap-2 mb-5">
              <span class="material-symbols-outlined text-secondary-container text-lg">lock</span>
              {{ __('Sécurité') }}
            </h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label for="password" class="block text-sm font-semibold text-primary mb-2">{{ __('Mot de passe *') }}</label>
                <input type="password" id="password" name="password" placeholder="••••••••" required
                  class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
              </div>
              <div>
                <label for="password_confirmation" class="block text-sm font-semibold text-primary mb-2">{{ __('Confirmer *') }}</label>
                <input type="password" id="password_confirmation" name="password_confirmation" placeholder="••••••••" required
                  class="w-full px-4 py-3.5 bg-white/80 backdrop-blur-sm border border-outline-variant/50 rounded-xl text-sm text-primary placeholder:text-outline" />
              </div>
            </div>
          </div>

          <div class="flex items-start gap-3 p-4 bg-surface-container-low/50 rounded-xl">
            <input type="checkbox" id="age_attestation" name="age_attestation" value="1" required class="mt-0.5 rounded border-outline-variant/50 text-secondary-container focus:ring-secondary-container/30" />
            <label for="age_attestation" class="text-xs text-on-surface-variant leading-relaxed">
              {{ __('Je confirme avoir au moins 14 ans') }}
            </label>
          </div>

          <!-- Conditions -->
          <div class="flex items-start gap-3 p-4 bg-surface-container-low/50 rounded-xl">
            <input type="checkbox" id="terms" name="terms" value="1" required class="mt-0.5 rounded border-outline-variant/50 text-secondary-container focus:ring-secondary-container/30" />
            <label for="terms" class="text-xs text-on-surface-variant leading-relaxed">
              {{ __('J\'accepte les') }} <a href="{{ route('terms') }}" class="text-secondary-container font-semibold hover:underline">{{ __('Conditions d\'utilisation') }}</a> {{ __('et la') }} <a href="{{ route('policy') }}" class="text-secondary-container font-semibold hover:underline">{{ __('politique de confidentialité') }}</a>
            </label>
          </div>

          <!-- Newsletter : consentement facultatif et distinct (LCAP) -->
          <div class="flex items-start gap-3 p-4 bg-surface-container-low/50 rounded-xl">
            <input type="checkbox" id="newsletter" name="newsletter" value="1" class="mt-0.5 rounded border-outline-variant/50 text-secondary-container focus:ring-secondary-container/30" />
            <label for="newsletter" class="text-xs text-on-surface-variant leading-relaxed">
              {{ __('Je souhaite recevoir les actualités et offres par e-mail') }}
            </label>
          </div>

          <button type="submit" class="w-full py-3.5 bg-secondary-container text-white font-bold rounded-xl hover:bg-secondary transition-all shadow-lg shadow-secondary-container/20">
            {{ __('Créer mon compte entreprise') }}
          </button>
        </form>

        <p class="text-center text-sm text-on-surface-variant mt-8">
          {{ __('Vous avez déjà un compte ?') }} <a href="{{ route('login') }}" class="text-secondary-container font-bold hover:underline">{{ __('Se connecter') }}</a>
        </p>

      </div>
    </div>
  </main>
@endsection

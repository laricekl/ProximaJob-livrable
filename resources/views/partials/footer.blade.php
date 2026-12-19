<footer class="w-full mt-auto border-t border-primary/5 bg-white/55 backdrop-blur-sm">
  <div class="max-w-6xl mx-auto px-4 py-3 md:px-10">
    <div class="flex flex-col sm:flex-row items-center justify-between gap-2 sm:gap-3 whitespace-nowrap text-xs sm:text-xs text-on-surface-variant">
      <a href="{{ route('welcome') }}" class="opacity-85 hover:opacity-100 transition-opacity shrink-0">
        <x-brand-logo icon-class="w-5 h-auto" text-class="text-xs font-bold font-serif text-primary tracking-tight" />
      </a>

      <nav class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 shrink min-w-0">
        <a href="{{ route('policy') }}" class="hover:text-secondary-container transition-colors">{{ __('Confidentialite') }}</a>
        <a href="{{ route('cookies.policy') }}" class="hover:text-secondary-container transition-colors">{{ __('Cookies') }}</a>
        <a href="{{ route('terms') }}" class="hover:text-secondary-container transition-colors">{{ __('Conditions') }}</a>
        <a href="{{ route('remboursement') }}" class="hover:text-secondary-container transition-colors">{{ __('Remboursement') }}</a>
        <a href="{{ route('contact') }}" class="hover:text-secondary-container transition-colors">{{ __('Contact') }}</a>
      </nav>

      <span class="text-outline shrink-0">© {{ date('Y') }} {{ $siteSettings?->site_nom ?? 'MatchJuste' }}.</span>
    </div>
  </div>
</footer>

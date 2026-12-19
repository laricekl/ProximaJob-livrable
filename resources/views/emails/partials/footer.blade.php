{{-- Pied commun des courriels MatchJuste : identification de l’expéditeur,
     adresse postale et contact. L’adresse reste à compléter par l’équipe
     (aucune entreprise constituée à ce jour) — ne pas inventer. --}}
<p style="margin: 0 0 5px 0;"><strong>MatchJuste</strong></p>
<p style="margin: 0 0 5px 0;">{{ __('[À COMPLÉTER PAR L’ÉQUIPE : adresse postale]') }}</p>
<p style="margin: 0 0 5px 0;">
  {{ __('Contact :') }}
  <a href="mailto:{{ config('mail.from.address') }}" style="color: inherit;">{{ config('mail.from.address') }}</a>
</p>
<p style="margin: 0;">&copy; {{ date('Y') }} MatchJuste. {{ __('Tous droits réservés.') }}</p>

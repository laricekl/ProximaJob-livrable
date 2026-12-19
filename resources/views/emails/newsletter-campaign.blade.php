<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family:Arial,sans-serif;color:#1f2937;line-height:1.6">
  <div style="max-width:640px;margin:0 auto;padding:24px">
    <h1 style="color:#111827">{{ $campaignSubject }}</h1>
    <div>{!! nl2br(e($campaignContent)) !!}</div>
    <hr style="margin-top:32px;border:0;border-top:1px solid #e5e7eb">
    {{-- Pied LCAP : identification de l'expéditeur, motif fondé sur le
         consentement exprès, adresse postale et désinscription. --}}
    <p style="font-size:12px;color:#6b7280">
      {{ __('Vous recevez ce message parce que vous avez consenti à recevoir l’infolettre de MatchJuste lors de la création de votre compte ou depuis vos consentements.') }}
    </p>
    <p style="font-size:12px;color:#6b7280">
      MatchJuste<br>
      [À COMPLÉTER PAR L'ÉQUIPE : adresse postale]
    </p>
    @if (!empty($unsubscribeUrl))
      <p style="font-size:12px;color:#6b7280">
        <a href="{{ $unsubscribeUrl }}" style="color:#6b7280;text-decoration:underline">{{ __('Se désinscrire de l’infolettre') }}</a>
        {{ __('— retrait immédiat, sans frais.') }}
      </p>
    @endif
  </div>
</body>
</html>

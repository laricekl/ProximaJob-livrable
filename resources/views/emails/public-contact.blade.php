<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body>
  <h1>{{ __('Nouveau message de contact') }}</h1>
  <p><strong>{{ __('Nom :') }}</strong> {{ $contact['firstname'] }} {{ $contact['name'] }}</p>
  <p><strong>{{ __('Courriel :') }}</strong> {{ $contact['email'] }}</p>
  <hr>
  <p>{!! nl2br(e($contact['message'])) !!}</p>
  <hr>
  <div style="font-size:12px;color:#6b7280">
    @include('emails.partials.footer')
  </div>
</body>
</html>

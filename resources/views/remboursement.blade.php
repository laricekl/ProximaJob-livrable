@extends('layouts.guest')
@section('title', __('Remboursement'))
@section('content')
  <main class="flex-grow pt-32">
    <x-public-page-hero
      title="{{ __('Politique de remboursement') }}"
      subtitle="{{ __('Dernière mise à jour : 18 décembre 2026') }}"
    />

    <section class="py-16 md:py-20 px-4 md:px-10 bg-surface-container-lowest">
      <div class="max-w-3xl mx-auto">
        <div class="prose prose-lg max-w-none space-y-8 text-on-surface-variant leading-relaxed">
          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('Document de travail') }}</h2>
            <p>{{ __('Brouillon de travail en attente de validation juridique. Ce texte ne constitue pas un avis d’avocat et ne doit pas être publié comme version définitive tant que les mentions [À COMPLÉTER PAR L’ÉQUIPE : …] n’ont pas été remplies et validées.') }}</p>
            <p>{{ __('Cette politique s’applique au forfait Entreprise de MatchJuste : 399 $ CAD par année, taxes TPS et TVQ en sus, pour 365 jours, en paiement unique par Stripe, sans renouvellement automatique.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('1. Principe : pas de remboursement automatique') }}</h2>
            <p>{{ __('L’annulation du forfait en cours de période, le changement d’idée, la non-utilisation des fonctionnalités ou l’absence d’embauche ne donnent pas lieu à un remboursement, en tout ou en partie. Après une annulation, l’accès aux fonctionnalités du forfait demeure actif jusqu’au terme des 365 jours déjà payés. Comme il n’y a aucun renouvellement automatique, aucun montant n’est prélevé à l’échéance.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('2. Cas donnant lieu à remboursement') }}</h2>
            <p>{{ __('Nous remboursons, en tout ou en partie selon le cas, dans les situations suivantes :') }}</p>
            <ul class="list-disc pl-6 space-y-2">
              <li>{{ __('Erreur de facturation : double prélèvement, montant erroné ou prélèvement malgré l’absence d’achat valide. Le montant prélevé en trop est remboursé intégralement.') }}</li>
              <li>{{ __('Service non fourni : le paiement a été confirmé mais le forfait n’a pas été activé et l’activation ne peut pas être complétée. Le paiement est remboursé intégralement.') }}</li>
              <li>{{ __('Interruption définitive du service imputable à MatchJuste avant le terme : remboursement proportionnel à la période payée mais non fournie.') }}</li>
              <li>{{ __('Tout autre cas où la loi impose un remboursement.') }}</li>
            </ul>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('3. Délai pour demander un remboursement') }}</h2>
            <p>{{ __('Présentez votre demande dès que vous constatez le problème et au plus tard 30 jours après l’événement (date du prélèvement erroné, ou date du paiement si le forfait n’a jamais été activé). Passé ce délai, nous examinerons quand même les erreurs manifestes de facturation, mais nous pourrons refuser les demandes tardives lorsque la loi le permet.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('4. Comment demander un remboursement') }}</h2>
            <p>{{ __('Écrivez à [À COMPLÉTER PAR L’ÉQUIPE : adresse courriel pour les demandes de remboursement] en indiquant l’adresse courriel du compte entreprise, la date et le montant du paiement, ainsi que le motif de la demande. N’envoyez jamais votre numéro de carte complet par courriel. Nous accuserons réception et vous répondrons après vérification auprès de Stripe.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('5. Mode et délai de remboursement') }}</h2>
            <p>{{ __('Tout remboursement approuvé est effectué par Stripe, sur le moyen de paiement d’origine, taxes ajustées le cas échéant. Nous émettons le remboursement dans les 10 jours ouvrables suivant son approbation et vous le confirmons par écrit; le délai d’apparition au compte dépend ensuite de votre institution financière et ne relève pas de nous.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('6. Droits légaux') }}</h2>
            <p>{{ __('La présente politique ne limite aucun droit que la loi vous reconnaît, notamment en vertu de la Loi sur la protection du consommateur du Québec lorsqu’elle s’applique. Pour toute question : [À COMPLÉTER PAR L’ÉQUIPE : adresse courriel pour les demandes de remboursement].') }}</p>
            <p>{{ __('Voir aussi :') }} <a href="{{ route('terms') }}" class="text-secondary-container font-semibold hover:underline">{{ __('Conditions d’utilisation') }}</a>.</p>
          </div>

        </div>
      </div>
    </section>
  </main>
@endsection

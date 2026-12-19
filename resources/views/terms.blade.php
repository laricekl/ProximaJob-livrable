@extends('layouts.guest')
@section('title', __('Conditions'))
@section('content')
  <main class="flex-grow pt-32">
    <x-public-page-hero
      title="{{ __('Conditions d’utilisation') }}"
      subtitle="{{ __('Dernière mise à jour : 18 décembre 2026') }}"
    />

    <section class="py-16 md:py-20 px-4 md:px-10 bg-white">
      <div class="max-w-3xl mx-auto">
        <div class="prose prose-lg max-w-none space-y-8 text-on-surface-variant leading-relaxed">
          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('Document de travail') }}</h2>
            <p>{{ __('Brouillon de travail en attente de validation juridique. Ce texte ne constitue pas un avis d’avocat et ne doit pas être publié comme version définitive tant que les mentions [À COMPLÉTER PAR L’ÉQUIPE : …] n’ont pas été remplies et validées.') }}</p>
            <p>{{ __('Les présentes conditions régissent l’utilisation de la plateforme MatchJuste, exploitée par [À COMPLÉTER PAR L’ÉQUIPE : raison sociale exacte], [À COMPLÉTER PAR L’ÉQUIPE : NEQ, si applicable], [À COMPLÉTER PAR L’ÉQUIPE : adresse postale complète]. En créant un compte ou en utilisant la plateforme, vous acceptez ces conditions et notre politique de confidentialité. Si vous ne les acceptez pas, n’utilisez pas la plateforme.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('1. Description du service') }}</h2>
            <p>{{ __('MatchJuste est une plateforme de mise en relation entre candidats et employeurs : consultation et publication d’offres d’emploi, envoi et suivi de candidatures, score de compatibilité et outils d’aide à la rédaction assistés par intelligence artificielle. MatchJuste n’est ni l’employeur, ni une agence de placement, ni partie au contrat de travail éventuel. Nous ne garantissons ni l’obtention d’un emploi, ni l’embauche d’un candidat, ni l’exactitude complète des offres publiées par les employeurs.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('2. Âge et compte') }}</h2>
            <p>{{ __('Vous devez avoir au moins 14 ans pour créer un compte. Vous vous engagez à fournir des renseignements exacts et à jour, à garder votre mot de passe confidentiel et à nous signaler toute utilisation non autorisée de votre compte. Vous êtes responsable des activités effectuées depuis votre compte.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('3. Candidats : service gratuit') }}</h2>
            <p>{{ __('L’utilisation de la plateforme par les candidats est gratuite : création du compte et du profil, consultation des offres et envoi de candidatures ne sont pas facturés. Aucun forfait payant candidat n’est offert. Si cette gratuité devait changer, les nouvelles conditions vous seraient présentées à l’avance et aucun montant ne serait prélevé sans votre acceptation expresse.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('4. Obligations des employeurs') }}</h2>
            <ul class="list-disc pl-6 space-y-2">
              <li>{{ __('Publier uniquement des offres réelles, licites et exactes (poste, conditions, lieu et rémunération lorsqu’elle est annoncée), et les retirer lorsqu’elles sont comblées ou expirées.') }}</li>
              <li>{{ __('Respecter les lois applicables en matière d’emploi et de droits de la personne : aucune offre ni aucun critère de sélection discriminatoire au sens de la Charte des droits et libertés de la personne du Québec, et aucune question interdite aux candidats.') }}</li>
              <li>{{ __('Ne jamais exiger de frais des candidats pour postuler ou être embauchés, et ne pas utiliser leurs renseignements personnels à d’autres fins que le recrutement visé.') }}</li>
              <li>{{ __('Fournir des renseignements d’entreprise exacts, dont le NEQ lorsqu’il est demandé, et tenir à jour les coordonnées de la personne responsable du compte.') }}</li>
            </ul>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('5. Contenu des utilisateurs et licence limitée') }}</h2>
            <p>{{ __('Vous demeurez propriétaire du contenu que vous déposez (CV, lettres, offres, descriptions). Vous nous accordez une licence limitée, non exclusive et révocable d’héberger, de reproduire et de transmettre ce contenu uniquement dans la mesure nécessaire au fonctionnement de la plateforme : par exemple, transmettre votre CV à l’employeur à qui vous postulez, calculer un score de compatibilité ou générer une reformulation que vous demandez. Cette licence prend fin lorsque vous supprimez le contenu ou votre compte, sous réserve des copies déjà transmises aux employeurs et des obligations légales de conservation.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('6. Forfait Entreprise : prix et paiement') }}</h2>
            <p>{{ __('Le forfait Entreprise coûte 399 $ CAD par année, taxes TPS et TVQ en sus. À titre indicatif, au taux combiné en vigueur au Québec (TPS 5 % et TVQ 9,975 %), le total estimé est de 458,75 $ CAD. Le montant exact, taxes comprises, est affiché avant le paiement et sur le reçu.') }}</p>
            <p>{{ __('Le forfait dure 365 jours à compter de son activation. Il s’agit d’un paiement unique par carte, traité par Stripe : il n’y a aucun renouvellement automatique et aucun prélèvement récurrent. À l’échéance, le forfait prend fin; pour continuer, l’employeur doit acheter un nouveau forfait. L’activation est automatique dès la confirmation du paiement par Stripe.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('7. Annulation et remboursement') }}</h2>
            <p>{{ __('L’employeur peut annuler son forfait en tout temps depuis son compte. L’annulation met fin à tout renouvellement (il n’y en a aucun d’automatique) et l’accès aux fonctionnalités du forfait demeure actif jusqu’au terme des 365 jours déjà payés. L’annulation ne donne pas lieu à un remboursement automatique. Les cas donnant lieu à remboursement (erreur de facturation, service non fourni, etc.), le délai pour les demander et le mode de remboursement sont décrits dans notre politique de remboursement.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('8. Intelligence artificielle : limites') }}</h2>
            <p>{{ __('Le score de compatibilité et les textes générés ou reformulés par intelligence artificielle sont des aides à la décision, pas des garanties. Ils peuvent contenir des erreurs ou des formulations inexactes. Il vous appartient de relire et de valider tout contenu avant de l’envoyer, et de ne pas fonder une décision d’embauche ou de candidature uniquement sur un score automatisé.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('9. Usages interdits et suspension') }}</h2>
            <p>{{ __('Il est interdit d’utiliser la plateforme à des fins illicites ou frauduleuses, de publier de fausses offres, de harceler d’autres utilisateurs, de tenter d’accéder sans autorisation à des comptes ou à des données, d’extraire massivement les contenus (scraping) ou de contourner les mesures de sécurité. En cas de manquement, nous pouvons suspendre ou fermer le compte concerné, après avis lorsque les circonstances le permettent, sans préjudice de nos autres recours.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('10. Propriété intellectuelle de la plateforme') }}</h2>
            <p>{{ __('La plateforme, son code, son design, ses textes et ses marques appartiennent à MatchJuste ou à ses concédants. Les présentes conditions ne vous accordent aucun droit sur ces éléments, sauf l’usage normal du service.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('11. Responsabilité') }}</h2>
            <p>{{ __('Nous déployons des efforts raisonnables pour assurer la disponibilité et la sécurité de la plateforme, sans garantir un fonctionnement ininterrompu ou sans erreur. Dans la mesure permise par la loi, notre responsabilité pour les dommages liés au service est limitée au montant que vous avez payé pour le forfait en cours; rien dans les présentes conditions n’exclut la responsabilité en cas de faute lourde ou intentionnelle, ni les droits que la loi vous reconnaît, notamment en matière de protection du consommateur.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('12. Protection des renseignements personnels') }}</h2>
            <p>{{ __('Le traitement de vos renseignements personnels est décrit dans notre politique de confidentialité, qui fait partie des présentes conditions.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('13. Modification des conditions') }}</h2>
            <p>{{ __('Nous pouvons modifier les présentes conditions. Toute modification importante vous sera annoncée au moins 30 jours avant son entrée en vigueur, par courriel ou par un avis dans la plateforme, sauf si la loi ou la sécurité exige une application plus rapide. Si vous refusez les nouvelles conditions, vous pouvez cesser d’utiliser la plateforme et annuler votre forfait; l’accès déjà payé demeure régi par les conditions en vigueur au moment de l’achat jusqu’à son terme.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('14. Droit applicable et contact') }}</h2>
            <p>{{ __('Les présentes conditions sont régies par les lois du Québec et les lois fédérales du Canada qui s’y appliquent. Tout litige relève des tribunaux du Québec, district de [À COMPLÉTER PAR L’ÉQUIPE : district judiciaire], sous réserve des règles d’ordre public applicables. Pour toute question : [À COMPLÉTER PAR L’ÉQUIPE : adresse courriel de contact pour les conditions d’utilisation].') }}</p>
            <p>{{ __('Voir aussi :') }} <a href="{{ route('policy') }}" class="text-secondary-container font-semibold hover:underline">{{ __('politique de confidentialité') }}</a> · <a href="{{ route('remboursement') }}" class="text-secondary-container font-semibold hover:underline">{{ __('politique de remboursement') }}</a>.</p>
          </div>

        </div>
      </div>
    </section>
  </main>
@endsection

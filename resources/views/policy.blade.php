@extends('layouts.guest')
@section('title', __('Confidentialité'))
@section('content')
  <main class="flex-grow pt-32">
    <x-public-page-hero
      title="{{ __('Politique de confidentialité') }}"
      subtitle="{{ __('Dernière mise à jour : 18 décembre 2026') }}"
    />

    <section class="py-16 md:py-20 px-4 md:px-10 bg-surface-container-lowest">
      <div class="max-w-3xl mx-auto">
        <div class="prose prose-lg max-w-none space-y-8 text-on-surface-variant leading-relaxed">
          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('Document de travail') }}</h2>
            <p>{{ __('Brouillon de travail en attente de validation juridique. Ce texte ne constitue pas un avis d’avocat et ne doit pas être publié comme version définitive tant que les mentions [À COMPLÉTER PAR L’ÉQUIPE : …] n’ont pas été remplies et validées.') }}</p>
            <p>{{ __('MatchJuste est une plateforme de mise en relation entre candidats et employeurs exploitée par [À COMPLÉTER PAR L’ÉQUIPE : raison sociale exacte], [À COMPLÉTER PAR L’ÉQUIPE : NEQ, si applicable], dont l’adresse est [À COMPLÉTER PAR L’ÉQUIPE : adresse postale complète]. La présente politique explique quels renseignements personnels nous recueillons, pourquoi, avec qui ils sont partagés et quels sont vos droits, conformément à la Loi sur la protection des renseignements personnels dans le secteur privé du Québec (Loi 25).') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('1. Responsable de la protection des renseignements personnels') }}</h2>
            <p>{{ __('La personne responsable de la protection des renseignements personnels est [À COMPLÉTER PAR L’ÉQUIPE : nom et titre de la personne responsable]. Vous pouvez la joindre à [À COMPLÉTER PAR L’ÉQUIPE : adresse courriel dédiée à la protection des renseignements personnels] ou par la page Contact du site. Toute demande d’accès, de rectification, de retrait de consentement ou de portabilité peut lui être adressée.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('2. Renseignements recueillis et finalités') }}</h2>
            <p>{{ __('Nous ne recueillons que les renseignements nécessaires aux finalités décrites ci-dessous :') }}</p>
            <ul class="list-disc pl-6 space-y-2">
              <li>{{ __('Compte et identité : nom, prénom, adresse courriel, mot de passe (conservé sous forme hachée), rôle (candidat ou employeur) et, si vous choisissez la connexion par Google ou Facebook, l’identifiant fourni par ce service. Finalité : créer et sécuriser votre compte, vous authentifier et communiquer avec vous au sujet du service.') }}</li>
              <li>{{ __('Coordonnées et localisation : adresse, ville et numéro de téléphone lorsque vous les fournissez. Finalité : situer votre profil ou vos offres, proposer des emplois à proximité et permettre le contact lié à une candidature.') }}</li>
              <li>{{ __('CV et profil professionnel : parcours, expériences, formations, compétences, langues, documents téléversés (CV, lettre de motivation) et préférences d’emploi. Finalité : présenter votre candidature aux employeurs que vous choisissez et alimenter les outils d’aide à la rédaction et de compatibilité décrits plus bas.') }}</li>
              <li>{{ __('Candidatures et échanges : offres auxquelles vous postulez, statut de vos candidatures, documents transmis et messages échangés dans le cadre du recrutement. Finalité : gérer le processus de candidature entre vous et l’employeur concerné.') }}</li>
              <li>{{ __('Score de compatibilité : résultat du calcul automatisé qui compare votre profil aux exigences d’une offre, ainsi que les éléments ayant servi au calcul. Finalité : aider candidats et employeurs à repérer les candidatures pertinentes (voir la section sur le traitement automatisé).') }}</li>
              <li>{{ __('Renseignements d’entreprise : nom de l’entreprise, NEQ, secteur, coordonnées professionnelles et offres publiées. Finalité : vérifier l’identité de l’employeur, publier ses offres et gérer son forfait.') }}</li>
              <li>{{ __('Paiement : le paiement du forfait Entreprise est traité par Stripe. Les numéros de carte sont transmis directement à Stripe et ne sont jamais conservés sur nos serveurs; nous recevons seulement la confirmation du paiement, le montant, la date et un identifiant de transaction. Finalité : activer le forfait, émettre les reçus et respecter nos obligations comptables et fiscales.') }}</li>
              <li>{{ __('Données techniques : adresse IP, journaux de connexion et d’erreurs, type d’appareil et de navigateur, et cookies décrits dans notre politique cookies. Finalité : sécurité, prévention des abus, diagnostic technique et fonctionnement du site.') }}</li>
            </ul>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('3. Consentement et retrait') }}</h2>
            <p>{{ __('Lorsque la loi l’exige, nous recueillons votre consentement de façon manifeste, libre et éclairée, pour des fins précises, avant ou au moment de la collecte. Les renseignements strictement nécessaires à la fourniture du service (compte, candidature que vous envoyez, paiement) sont traités pour exécuter le contrat qui nous lie. Les usages facultatifs, comme les cookies non essentiels ou les communications promotionnelles, ne sont activés qu’avec votre consentement distinct.') }}</p>
            <p>{{ __('Vous pouvez retirer votre consentement en tout temps, aussi facilement que vous l’avez donné, depuis les réglages de votre compte, le panneau de gestion des cookies ou en écrivant à la personne responsable. Le retrait ne remet pas en cause la licéité des traitements déjà effectués, mais il peut limiter certaines fonctionnalités facultatives.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('4. Partage avec les employeurs') }}</h2>
            <p>{{ __('Votre CV et vos coordonnées ne sont transmis à un employeur que lorsque vous postulez à l’une de ses offres ou que vous rendez votre profil visible à cette fin. L’employeur reçoit alors les renseignements nécessaires à l’évaluation de votre candidature et devient responsable de l’usage qu’il en fait dans son processus de recrutement. Nous ne vendons pas vos renseignements personnels et nous ne les communiquons pas à des tiers à des fins de marketing.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('5. Sous-traitants et fournisseurs') }}</h2>
            <p>{{ __('Nous faisons appel aux fournisseurs suivants, uniquement pour les finalités indiquées et dans la mesure nécessaire :') }}</p>
            <ul class="list-disc pl-6 space-y-2">
              <li>{{ __('Hébergement : OVH, centre de données de Beauharnois (Québec), hébergement visé pour la plateforme [À COMPLÉTER PAR L’ÉQUIPE : confirmer l’hébergeur et la région au déploiement].') }}</li>
              <li>{{ __('Paiement : Stripe, pour le traitement des paiements par carte du forfait Entreprise.') }}</li>
              <li>{{ __('Courriel : [À COMPLÉTER PAR L’ÉQUIPE : nom du fournisseur d’envoi de courriels], pour les courriels transactionnels (vérification de compte, réinitialisation de mot de passe, avis de candidature).') }}</li>
              <li>{{ __('Connexion par un tiers : Google et Facebook (OAuth), uniquement si vous choisissez ce mode de connexion.') }}</li>
              <li>{{ __('Intelligence artificielle et traduction : DeepSeek et Google Gemini pour l’aide à la rédaction et à l’analyse de CV et d’offres, et DeepL ou Google Gemini pour la traduction de contenus. Les textes nécessaires à la tâche demandée leur sont transmis à cette seule fin.') }}</li>
            </ul>
            <p>{{ __('Avant tout usage en production, nous nous engageons à vérifier les conditions de chaque fournisseur, notamment quant à la conservation des données transmises et à leur réutilisation éventuelle pour entraîner des modèles, et à ne retenir que des configurations et des ententes écrites compatibles avec la présente politique. Tant que cette vérification n’est pas complétée et documentée, aucune affirmation contraire ne doit être tenue pour acquise.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('6. Transferts hors du Québec') }}</h2>
            <p>{{ __('Certains fournisseurs (notamment Stripe, Google, Facebook, DeepSeek, Gemini et DeepL) traitent des renseignements à l’extérieur du Québec, et parfois à l’extérieur du Canada. Avant de communiquer des renseignements personnels hors du Québec, nous réalisons une évaluation des facteurs relatifs à la vie privée (EFVP) tenant compte de la sensibilité des renseignements, des fins poursuivies, des mesures de protection du fournisseur et du régime juridique applicable dans le territoire concerné. La communication n’a lieu que si l’EFVP conclut à une protection adéquate, et elle est encadrée par une entente écrite avec le fournisseur.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('7. Traitement automatisé et profilage') }}</h2>
            <p>{{ __('La plateforme calcule un score de compatibilité entre un profil candidat et une offre d’emploi à partir d’éléments comme les compétences, l’expérience, la formation, la localisation et les exigences de l’offre. Des outils d’intelligence artificielle peuvent aussi proposer des reformulations de CV ou de lettres. Ce score est une aide au tri : il ne constitue ni une décision d’embauche ni un refus, et la décision finale appartient toujours à l’employeur ou au candidat.') }}</p>
            <p>{{ __('Si une décision vous concernant repose exclusivement sur un traitement automatisé, vous pouvez demander à connaître les renseignements utilisés, les principales raisons et les principaux facteurs ayant mené au résultat, présenter vos observations et demander une révision par une personne. Écrivez à la personne responsable indiquée à la section 1; nous répondrons dans le délai prévu à la section 9.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('8. Conservation') }}</h2>
            <p>{{ __('Nous conservons chaque catégorie de renseignements seulement le temps nécessaire à sa finalité, puis nous la détruisons ou l’anonymisons de façon sécuritaire :') }}</p>
            <ul class="list-disc pl-6 space-y-2">
              <li>{{ __('Compte, profil, CV et candidatures : jusqu’à la suppression de votre compte ou votre demande de suppression, sous réserve des obligations légales de conservation.') }}</li>
              <li>{{ __('Notifications dans la plateforme : 12 mois.') }}</li>
              <li>{{ __('Journal d’audit des actions administratives : 30 jours.') }}</li>
              <li>{{ __('Journaux techniques et de sécurité : 14 jours.') }}</li>
              <li>{{ __('Choix de consentement aux cookies : 6 mois.') }}</li>
              <li>{{ __('Preuves de paiement et documents comptables et fiscaux : [À COMPLÉTER PAR L’ÉQUIPE : durée de conservation comptable et fiscale applicable, à valider avec un comptable].') }}</li>
              <li>{{ __('Registre des incidents de confidentialité : 5 ans, conformément à la loi.') }}</li>
            </ul>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('9. Vos droits') }}</h2>
            <p>{{ __('Vous pouvez demander l’accès aux renseignements personnels que nous détenons sur vous, leur rectification s’ils sont inexacts, incomplets ou équivoques, le retrait de votre consentement, la suppression de votre compte et, lorsque la loi le prévoit, la communication de vos renseignements informatisés dans un format technologique structuré et couramment utilisé (portabilité) ou leur transfert à un autre organisme.') }}</p>
            <p>{{ __('Adressez votre demande à la personne responsable (section 1). Nous pourrons vérifier votre identité avant de répondre. Nous répondons au plus tard dans les 30 jours suivant la réception de la demande; si nous devons refuser en tout ou en partie, nous vous expliquerons pourquoi et vous indiquerons les recours possibles.') }}</p>
            <p>{{ __('Si vous estimez que vos droits n’ont pas été respectés, vous pouvez déposer une plainte auprès de la Commission d’accès à l’information du Québec (CAI). Nous vous invitons d’abord à nous écrire afin que nous puissions tenter de régler la situation.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('10. Mineurs') }}</h2>
            <p>{{ __('Le service est réservé aux personnes de 14 ans et plus. Pour un mineur de moins de 14 ans, les renseignements personnels ne peuvent être recueillis qu’avec le consentement du titulaire de l’autorité parentale ou du tuteur. Si nous apprenons qu’un compte a été créé en contravention de cette règle, nous le fermerons et supprimerons les renseignements concernés.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('11. Incidents de confidentialité') }}</h2>
            <p>{{ __('En cas d’incident de confidentialité présentant un risque de préjudice sérieux, nous aviserons avec diligence la Commission d’accès à l’information du Québec et les personnes concernées, conformément à la loi, et nous prendrons des mesures raisonnables pour diminuer le risque de préjudice et éviter que des incidents semblables se reproduisent. Chaque incident est consigné dans un registre conservé 5 ans.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('12. Sécurité') }}</h2>
            <p>{{ __('Nous mettons en œuvre des mesures de sécurité techniques et organisationnelles proportionnées à la sensibilité des renseignements : chiffrement des communications, mots de passe hachés, accès restreint selon les rôles, journaux d’audit et sauvegardes. Aucun système n’étant infaillible, nous ne pouvons garantir une sécurité absolue; signalez-nous sans tarder toute activité suspecte sur votre compte.') }}</p>
          </div>

          <div>
            <h2 class="text-xl font-bold font-serif text-primary mb-3">{{ __('13. Modifications et contact') }}</h2>
            <p>{{ __('Nous pouvons modifier la présente politique pour refléter l’évolution du service ou de la loi. La date de mise à jour figure en haut de la page; en cas de changement important, nous vous en aviserons par courriel ou par un avis dans la plateforme avant son entrée en vigueur. Pour toute question : [À COMPLÉTER PAR L’ÉQUIPE : adresse courriel dédiée à la protection des renseignements personnels].') }}</p>
            <p>{{ __('Voir aussi :') }} <a href="{{ route('cookies.policy') }}" class="text-secondary-container font-semibold hover:underline">{{ __('politique cookies') }}</a>.</p>
          </div>

        </div>
      </div>
    </section>
  </main>
@endsection

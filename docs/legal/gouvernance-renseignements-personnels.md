# Gouvernance des renseignements personnels — MatchJuste

> Document interne de travail (brouillon, pas un avis d'avocat). Il décrit les
> règles de gouvernance prévues par la Loi 25 (art. 3.1 et 3.2) et les
> décisions qui restent à prendre. Dernière mise à jour : 18 décembre 2026.

## 1. Rôles et responsabilités

- **Personne responsable de la protection des renseignements personnels**
  (art. 3.1) : par défaut, la personne ayant la plus haute autorité; la
  fonction peut être déléguée par écrit. Nom et titre :
  [À COMPLÉTER PAR L'ÉQUIPE : nom, titre, courriel dédié]. Son titre et ses
  coordonnées doivent être publiés (politique de confidentialité, site web).
  Responsabilités : approuver les EFVP, recevoir les demandes d'accès/
  rectification/portabilité et les plaintes, tenir le registre des incidents,
  décider des notifications à la CAI et aux personnes, former l'équipe.
- **Équipe de développement** : appliquer la protection dès la conception
  (paramètres les plus protecteurs par défaut), minimisation, journalisation,
  purges automatiques des durées de conservation, sécurité des accès.
- **Toute personne ayant accès aux données** : accès limité au nécessaire,
  aucun usage personnel, signalement immédiat de tout incident ou accès indu.
- [À COMPLÉTER PAR L'ÉQUIPE : suppléant de la personne responsable,
  processus d'accueil/formation des nouveaux membres, engagements de
  confidentialité signés].

## 2. Inventaire et finalités

L'inventaire des catégories recueillies et de leurs finalités est celui de la
politique de confidentialité publique (compte, coordonnées, CV, candidatures,
score de compatibilité, NEQ, paiement via Stripe sans carte conservée, données
techniques). Toute nouvelle catégorie, finalité ou fournisseur exige, avant
mise en production : mise à jour de la politique, consentement si requis, et
EFVP si transfert hors du Québec ou nouveau système (art. 3.3).

## 3. Conservation et destruction

| Catégorie | Durée | Mécanisme |
|---|---|---|
| Compte, profil, CV, candidatures | Jusqu'à suppression du compte ou demande de suppression | Suppression/anonymisation [À COMPLÉTER PAR L'ÉQUIPE : délai technique maximal après la demande] |
| Notifications dans la plateforme | 12 mois | Purge automatique |
| Journal d'audit administratif | 30 jours | Purge automatique |
| Journaux techniques et de sécurité | 14 jours | Rotation/purge automatique |
| Choix de consentement aux cookies | 6 mois (180 jours) | Expiration du cookie |
| Preuves de paiement, comptabilité, taxes | [À COMPLÉTER PAR L'ÉQUIPE : durée à valider avec un comptable] | Archivage restreint |
| Registre des incidents | 5 ans | Voir `registre-incidents.md` |
| Sauvegardes | [À COMPLÉTER PAR L'ÉQUIPE : rétention des sauvegardes et délai de purge après suppression d'un compte] | [À COMPLÉTER] |

La destruction doit être sécuritaire et documentée; l'anonymisation n'est
utilisée que si elle est irréversible au sens de la loi.

## 4. Droits des personnes et plaintes

- Demandes d'accès, de rectification, de retrait de consentement, de
  suppression et de portabilité : réponse au plus tard **30 jours** après
  réception; vérification d'identité proportionnée; refus motivé par écrit
  avec indication des recours (plainte à la CAI).
- Procédure interne : [À COMPLÉTER PAR L'ÉQUIPE : canal de réception, registre
  des demandes, gabarits de réponse FR/EN, responsable du suivi des délais].
- Plaintes : accusé de réception, examen par la personne responsable, réponse
  écrite; si la plainte est fondée, mesures correctives et suivi. La personne
  peut toujours s'adresser à la Commission d'accès à l'information du Québec.

## 5. Fournisseurs et transferts

Aucun nouveau fournisseur traitant des renseignements personnels sans :
évaluation (EFVP si hors Québec, voir `efvp-transferts-hors-quebec.md`),
entente écrite de confidentialité et de protection des renseignements, et mise
à jour de la politique de confidentialité. Fournisseurs actuels ou visés :
OVH Beauharnois (hébergement), Stripe (paiement), fournisseur de courriel
[À COMPLÉTER PAR L'ÉQUIPE : nom], Google/Facebook OAuth, DeepSeek, Google
Gemini, DeepL.

## 6. Décisions réservées — à trancher avec un avocat

Ces points ne doivent pas être tranchés par les textes seuls; ils exigent une
décision d'affaires éclairée, idéalement validée par un avocat en droit de la
protection des renseignements personnels :

1. **Agent de renseignements personnels** : qui est désigné (nom, titre),
   délégation écrite, publication des coordonnées, suppléance.
2. **Constitution de l'entreprise** : raison sociale, NEQ, adresse postale —
   requis pour la politique, les conditions, les courriels (LCAP) et les
   factures (TPS/TVQ : numéros d'inscription [À COMPLÉTER PAR L'ÉQUIPE]).
3. **Durées de conservation** : durées comptables/fiscales, rétention des
   sauvegardes, délai de purge après suppression, conservation des candidatures
   après la fin d'un processus d'embauche.
4. **DeepSeek** : maintenir, restreindre (retrait des identifiants directs,
   données minimales) ou retirer, au vu de l'EFVP; même question pour les
   paliers gratuits de Gemini et DeepL (conservation et entraînement).
5. **Traitement automatisé** : information à donner sur le score de
   compatibilité, procédure de révision humaine, documentation des facteurs.
6. **Mineurs** : mécanisme de vérification de l'âge (14 ans et plus) et
   consentement parental pour les moins de 14 ans.
7. **Conditions de vente** : validation des clauses prix/taxes, annulation sans
   remboursement automatique et politique de remboursement au regard de la Loi
   sur la protection du consommateur et du Code civil.
8. **Domaine et courriels** : achat de matchjuste.ca (non acheté à ce jour),
   adresses officielles (responsable RP, support, remboursements), adresse
   postale pour les courriels commerciaux (LCAP).
9. **Hébergement** : confirmation OVH Beauharnois, emplacement des sauvegardes,
   accès de support depuis l'extérieur du Québec.

## 7. Révision

Ce document, la politique de confidentialité, les conditions d'utilisation, la
politique cookies et la politique de remboursement sont revus
[À COMPLÉTER PAR L'ÉQUIPE : fréquence, ex. annuellement] et à tout changement
important du service, des fournisseurs ou de la loi. Les versions publiées
portent leur date de mise à jour.

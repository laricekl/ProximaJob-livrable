# Registre des incidents de confidentialité — MatchJuste

> Document interne de travail (brouillon, pas un avis d'avocat).
> Référence : Loi sur la protection des renseignements personnels dans le
> secteur privé du Québec (Loi 25), art. 3.5 à 3.8.
> Dernière mise à jour : 18 décembre 2026.

## 1. Objet

Consigner tout incident de confidentialité touchant des renseignements
personnels détenus par MatchJuste : accès, utilisation ou communication non
autorisés, perte, vol, atteinte à la protection, etc. Le registre est conservé
**5 ans** à compter de la date à laquelle l'entreprise a eu connaissance de
l'incident (art. 3.8). Il doit pouvoir être transmis à la Commission d'accès
à l'information (CAI) sur demande.

Responsable du registre : [À COMPLÉTER PAR L'ÉQUIPE : nom et titre de la
personne responsable de la protection des renseignements personnels].
Emplacement du registre rempli : [À COMPLÉTER PAR L'ÉQUIPE : emplacement
sécurisé, accès restreint — ne pas conserver les incidents réels dans le dépôt
Git public; ce fichier ne contient que le modèle et la procédure].

## 2. Procédure en cas d'incident

1. **Détecter et contenir** : dès la découverte, limiter l'atteinte (couper
   l'accès, révoquer les clés/sessions, isoler le système touché) sans détruire
   les preuves (journaux, captures horodatées).
2. **Alerter à l'interne** : aviser immédiatement la personne responsable de la
   protection des renseignements personnels. [À COMPLÉTER PAR L'ÉQUIPE : canal
   d'alerte interne et délai maximal, ex. 1 heure].
3. **Évaluer le risque de préjudice sérieux** : sensibilité des renseignements,
   conséquences appréhendées (vol d'identité, fraude, humiliation, perte
   d'emploi…), probabilité d'utilisation malveillante, nombre de personnes
   touchées, durée d'exposition, mesures déjà en place.
4. **Consigner au registre** (modèle ci-dessous), même si le risque est jugé
   faible.
5. **Notifier, si risque de préjudice sérieux** (art. 3.5) :
   - la **Commission d'accès à l'information du Québec**, avec diligence, via
     son formulaire de déclaration d'incident;
   - les **personnes concernées**, avec diligence, sauf si la notification est
     susceptible d'entraver une enquête d'un organisme chargé de l'application
     d'une loi (dans ce cas, notifier dès que l'entrave cesse);
   - tout organisme ou personne susceptible de diminuer le risque, en ne
     communiquant que les renseignements nécessaires, sans consentement de la
     personne concernée (art. 3.6).
6. **Corriger et prévenir** : mesures correctives, suivi, vérification que des
   incidents semblables ne se reproduisent pas; mettre à jour l'EFVP et la
   politique de confidentialité si nécessaire.
7. **Clore** : dater la clôture, archiver les preuves, conserver l'entrée
   5 ans.

Contenu minimal des notifications (CAI et personnes) : description de
l'incident, dates (survenue, découverte), catégories de renseignements,
nombre de personnes touchées, mesures prises, coordonnées de la personne
responsable, et pour les personnes : ce qu'elles peuvent faire pour se
protéger (changer leur mot de passe, surveiller leurs comptes…).

## 3. Modèle d'entrée au registre

Copier ce bloc pour chaque incident (dans l'emplacement sécurisé, pas ici) :

```markdown
### Incident n° [À COMPLÉTER : numéro séquentiel]
- Date et heure de survenue (estimée) :
- Date et heure de découverte :
- Découvert par / signalé par :
- Description factuelle de l'incident :
- Systèmes, fournisseurs et données touchés :
- Catégories de renseignements personnels concernés :
- Nombre de personnes touchées (estimation puis confirmé) :
- Évaluation du risque de préjudice sérieux (sensibilité, conséquences,
  probabilité) et conclusion :
- Mesures de confinement immédiates :
- Notification CAI : oui/non, date, référence du dossier :
- Notification des personnes concernées : oui/non, date, moyen, modèle utilisé :
- Notification d'autres organismes (art. 3.6) : qui, quoi, quand :
- Mesures correctives et préventives, responsables et échéances :
- Suivi / vérification de l'efficacité :
- Date de clôture et par qui :
- Date de destruction prévue de l'entrée (découverte + 5 ans) :
```

## 4. Points à décider par l'équipe

- [À COMPLÉTER PAR L'ÉQUIPE : nom/titre de la personne responsable et
  suppléant en son absence]
- [À COMPLÉTER PAR L'ÉQUIPE : emplacement sécurisé du registre rempli et liste
  des personnes y ayant accès]
- [À COMPLÉTER PAR L'ÉQUIPE : modèles de lettre/courriel de notification aux
  personnes, FR et EN, validés par un avocat]
- [À COMPLÉTER PAR L'ÉQUIPE : seuil interne d'escalade et astreinte]

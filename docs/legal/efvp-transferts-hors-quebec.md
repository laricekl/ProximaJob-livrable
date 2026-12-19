# EFVP — Transferts de renseignements personnels hors du Québec

> Document interne de travail (brouillon, pas un avis d'avocat).
> Référence : Loi 25, art. 17 (communication hors du Québec) et art. 3.3
> (évaluation des facteurs relatifs à la vie privée).
> Dernière mise à jour : 18 décembre 2026.
> Règle : aucune communication hors du Québec avant que l'EFVP du fournisseur
> conclue à une protection adéquate et qu'une entente écrite l'encadre.

## 1. Canevas d'évaluation (à remplir pour chaque fournisseur)

1. **Fournisseur et service** : nom, fonction, pays/régions de traitement.
2. **Renseignements communiqués** : catégories, sensibilité, volume, personnes
   concernées (candidats, employeurs, visiteurs).
3. **Fins poursuivies** : pourquoi ce fournisseur, alternatives au Québec ou au
   Canada envisagées et pourquoi écartées.
4. **Mesures de protection du fournisseur** : chiffrement en transit/au repos,
   contrôle d'accès, certifications (SOC 2, ISO 27001…), sous-traitants du
   fournisseur, conservation et suppression, réutilisation des données
   (notamment entraînement de modèles d'IA).
5. **Régime juridique du territoire** : lois applicables, accès gouvernemental
   possible, droits des personnes, recours.
6. **Risques résiduels et mesures d'atténuation** : minimisation, pseudonymisation,
   retrait des identifiants directs avant envoi, configuration (opt-out
   d'entraînement, région de traitement, durée de conservation).
7. **Conclusion** : protection adéquate oui/non, conditions, date, évaluateur,
   approbation de la personne responsable. Réévaluation : [À COMPLÉTER PAR
   L'ÉQUIPE : fréquence, ex. annuellement et à tout changement de fournisseur,
   de conditions ou de pays de traitement].

## 2. Évaluations par fournisseur

### 2.1 DeepSeek (IA — analyse/reformulation de CV et d'offres)

- Renseignements : textes de CV, lettres, descriptions d'offres soumis à
  l'outil; peuvent contenir nom, coordonnées, parcours complet.
- Traitement : API DeepSeek (api.deepseek.com) — pays de traitement
  [À COMPLÉTER PAR L'ÉQUIPE : confirmer les pays de traitement et de
  conservation selon les conditions en vigueur].
- Points critiques : conditions de conservation et de réutilisation pour
  entraînement; accès gouvernemental dans le territoire concerné; absence
  d'entente de traitement négociée à ce jour.
- Mesures à évaluer : retrait des identifiants directs avant envoi
  (nom, courriel, téléphone, adresse), envoi du strict nécessaire, ou
  remplacement par un fournisseur offrant des garanties contractuelles
  documentées.
- Conclusion : **[À COMPLÉTER PAR L'ÉQUIPE : décision — maintenir, restreindre
  ou retirer DeepSeek; décision réservée, voir gouvernance]**. Tant que la
  conclusion n'est pas « protection adéquate » documentée, ne pas affirmer aux
  utilisateurs que leurs données ne servent pas à entraîner des modèles tiers.

### 2.2 Google Gemini (IA et traduction)

- Renseignements : mêmes catégories que DeepSeek selon l'usage (CV, lettres,
  offres, textes à traduire).
- Traitement : API Google (generativelanguage.googleapis.com) — régions
  [À COMPLÉTER PAR L'ÉQUIPE : confirmer régions et conditions du palier
  utilisé, gratuit vs payant, quant à la conservation et à l'entraînement].
- Mesures à évaluer : palier/conditions excluant l'entraînement sur les
  données envoyées, minimisation et retrait des identifiants directs,
  entente de traitement des données (DPA) Google.
- Conclusion : [À COMPLÉTER PAR L'ÉQUIPE : conclusion, conditions, date,
  évaluateur].

### 2.3 DeepL (traduction)

- Renseignements : textes d'offres et de contenus à traduire; peuvent contenir
  des renseignements personnels si l'offre ou le texte en contient.
- Traitement : API DeepL (api-free.deepl.com ou api.deepl.com) — pays/régions
  [À COMPLÉTER PAR L'ÉQUIPE : confirmer selon le palier gratuit ou Pro].
- Mesures à évaluer : conditions de conservation par palier, DPA, ne traduire
  que les contenus nécessaires, retirer les identifiants directs.
- Conclusion : [À COMPLÉTER PAR L'ÉQUIPE : conclusion, conditions, date,
  évaluateur].

### 2.4 Stripe (paiement du forfait Entreprise)

- Renseignements : données de carte transmises directement à Stripe (jamais
  conservées chez MatchJuste), montant, courriel de facturation, identifiants
  de transaction reçus en retour.
- Traitement : Stripe, infrastructures hors du Québec
  [À COMPLÉTER PAR L'ÉQUIPE : pays de traitement selon l'entente Stripe en
  vigueur].
- Mesures : conformité PCI DSS de Stripe, entente de traitement des données,
  ne transmettre aucune donnée de candidature ou de CV.
- Conclusion : [À COMPLÉTER PAR L'ÉQUIPE : conclusion, conditions, date,
  évaluateur].

### 2.5 Fournisseur de courriel transactionnel

- Fournisseur : [À COMPLÉTER PAR L'ÉQUIPE : nom du fournisseur SMTP/envoi —
  aucun fournisseur nommé dans la configuration actuelle].
- Renseignements : adresse courriel, nom, contenu des avis (vérification de
  compte, réinitialisation, statut de candidature).
- Traitement : [À COMPLÉTER PAR L'ÉQUIPE : pays/régions, conservation des
  journaux d'envoi].
- Conclusion : [À COMPLÉTER PAR L'ÉQUIPE : conclusion, conditions, date,
  évaluateur].

### 2.6 Google et Facebook OAuth (connexion par un tiers)

- Renseignements : identifiant du compte tiers, nom et courriel fournis par le
  service, uniquement si l'utilisateur choisit ce mode de connexion.
- Traitement : Google / Meta, hors du Québec.
- Mesures : ne demander que les portées (scopes) minimales (identité et
  courriel), ne pas importer de contacts ni de contenu social.
- Conclusion : [À COMPLÉTER PAR L'ÉQUIPE : conclusion, conditions, date,
  évaluateur].

### 2.7 Hébergement OVH Beauharnois (au Québec)

- Hébergement visé : OVH, centre de données de Beauharnois (Québec) — donc pas
  un transfert hors du Québec pour les données hébergées, sous réserve de
  confirmer [À COMPLÉTER PAR L'ÉQUIPE : hébergeur, région, emplacement des
  sauvegardes et accès de support OVH depuis l'extérieur du Québec, le cas
  échéant].

## 3. Suivi

| Fournisseur | EFVP complétée le | Conclusion | Entente écrite | Prochaine réévaluation |
|---|---|---|---|---|
| DeepSeek | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] |
| Google Gemini | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] |
| DeepL | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] |
| Stripe | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] |
| Courriel | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] |
| Google/Facebook OAuth | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] |
| OVH Beauharnois | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] | [À COMPLÉTER] |

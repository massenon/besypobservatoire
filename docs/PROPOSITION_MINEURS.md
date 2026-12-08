# PROPOSITION : prise en charge des victimes mineures

Projet **besypo-laravel**. Version 0.1, 7 décembre 2026. Statut : **proposition à valider par un juriste** (droit béninois de la protection de l'enfance et de la protection des données, APDP) puis par BESYP. Rien de ce document n'est implémenté en phase 0 ; il cadrera les phases 4 (victimes) et 5 (cas) ainsi que la formation des pairs.

> Mention obligatoire : **à valider par un juriste**. Les références légales (âge de la majorité, obligation de signalement, autorités compétentes) ne sont pas citées ici faute de vérification : elles doivent être confirmées par un juriste béninois avant toute mise en production.

## 1. Repérage de l'âge
- Champ `date_naissance` (chiffré) ou, à défaut, `tranche_age` obligatoire à la création de la victime : moins de 15 ans, 15-17 ans, 18 ans et plus, non précisé.
- La valeur « non précisé » est acceptée mais déclenche un rappel au pair et un indicateur « âge à vérifier » dans la fiche ; elle est bloquante pour la clôture du cas.
- Calcul automatique du statut `mineur` à partir de la date de naissance ; recalcul à la majorité (passage automatique en dossier adulte, journalisé).
- Seuils : l'âge de la majorité civile et l'âge de consentement spécifique sont des **paramètres** (`parametres`), jamais codés en dur. Valeur initiale à fixer par le juriste (la charte des pairs évoque 15 ans pour l'inscription des pairs, ce qui est un autre sujet).

## 2. Consentement du représentant légal ou de l'autorité compétente
- Pour une victime mineure, le consentement écrit (case, date, version du texte, pièce signée téléversable en stockage privé) est celui du **représentant légal**, ou de l'**autorité compétente** lorsque le représentant légal est l'auteur présumé ou absent.
- Texte de consentement distinct, versionné (`textes_consentement`, type `mineur`) ; champs : identité et lien du signataire, date, pièce signée.
- Si aucun consentement n'est possible sans mettre l'enfant en danger : procédure d'exception documentée (décision de l'administrateur désigné, motif tracé, information de l'autorité compétente), jamais décidée par le seul pair.
- L'avis de l'enfant est recueilli et consigné dans la mesure de sa maturité.

## 3. Signalement et protection de l'enfance (à vérifier par un juriste)
- Déterminer si les pairs et BESYP sont soumis à une **obligation de signalement** (autorités judiciaires, services sociaux, brigade des mineurs, centres de promotion sociale) et dans quel délai.
- Prévoir dans la fiche cas : indicateur « danger imminent », rubrique « signalement effectué » (date, autorité, référence, auteur), rappel d'échéance paramétrable.
- Le signalement relève d'un **administrateur référent protection de l'enfance** désigné par BESYP ; le pair alerte, il ne décide pas seul.
- Conflit possible entre secret professionnel, confidentialité promise et obligation de signaler : à trancher par le juriste et à expliquer dans la charte du pair.

## 4. Restrictions d'accès
- Dossier mineur : visible uniquement du pair responsable, des administrateurs habilités et de l'administrateur référent ; jamais en recherche globale ni en annuaire.
- Permission dédiée `victimes.consulter-mineurs` (admin) ; pair : seulement ses dossiers, après formation validée (drapeau `formation_mineurs_validee_le` sur le pair).
- Chaque consultation d'un dossier mineur écrit une entrée du journal d'accès (sans contenu métier).
- Pas de photo, pas de nom de l'établissement scolaire en clair dans les listes ; initiales dans les listes et notifications.
- Chat interne : aucune donnée identifiante du mineur dans les messages (consigne et contrôle d'interface).
- Aucune notification e-mail ne mentionne le mineur.

## 5. Champs spécifiques
- Représentant légal ou autorité référente : nom, lien, téléphone (chiffrés).
- Contexte de protection : scolarisation, situation familiale, présence d'un adulte de confiance (facultatifs, chiffrés).
- Orientation sexuelle et identité de genre : **non collectées pour les mineurs** par défaut (donnée sensible aggravée) ; collecte possible uniquement avec accord explicite documenté et validé par le juriste.
- Rubrique « signalement » (voir §3) et « mesures de protection mises en place ».
- Date de passage à la majorité (calculée).

## 6. Anonymisation et exports
- Aucun export de liste ne contient d'identité de mineur ; exports statistiques agrégés avec seuil de confidentialité renforcé (au moins 10 au lieu de 5) et tranches d'âge, jamais la date de naissance exacte.
- Les champs `orientation` et `identité de genre` ne sont jamais exportés pour un mineur.
- Anonymisation irréversible à la majorité si l'ancien mineur le demande, ou selon la durée de conservation décidée (voir DECISIONS.md, rétention illimitée par défaut et son risque).
- L'import des données historiques traite les mineurs en lot séparé avec revue manuelle.

## 7. Formation des pairs
- Module de formation obligatoire avant d'accéder aux dossiers de mineurs : repérage des signes de danger, écoute adaptée à l'âge, limites de la confidentialité, procédure de signalement, gestes à éviter (promesse de secret absolu, enquête personnelle, confrontation de l'auteur).
- Attestation de formation datée enregistrée sur la fiche du pair ; renouvellement annuel proposé.
- Fiche réflexe d'une page accessible depuis chaque dossier mineur (numéros d'urgence locaux à renseigner par BESYP, aucun numéro inventé ici).
- Débriefing et soutien psychologique des pairs confrontés à des cas de mineurs.

## 8. Points ouverts pour le juriste et BESYP
1. Âge de la majorité et âge de discernement applicables, y compris pour consentir seul à un accompagnement.
2. Obligation, délai et destinataire du signalement ; responsabilité du pair et de l'association.
3. Valeur d'un consentement donné par une autorité (à définir : laquelle).
4. Durée de conservation des dossiers de mineurs (la décision actuelle est « illimitée », à réévaluer).
5. Désignation de l'administrateur référent protection de l'enfance.
6. Transfert éventuel de dossiers vers des services de l'État et cadre de partage de données.

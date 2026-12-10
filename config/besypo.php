<?php

declare(strict_types=1);

/*
 * Paramètres propres à besypo-laravel (aucun secret ici : les secrets vivent dans .env).
 * Durées en secondes sauf mention contraire. Politique confirmée par le client le 2026-12-07.
 */
return [
    'contact_email' => env('CONTACT_EMAIL'),

    // Clé des empreintes HMAC (recherche exacte sur champs chiffrés). Distincte d'APP_KEY ; aucune valeur de repli.
    'hash_key' => env('BESYPO_HASH_KEY'),

    // Seuils d'âge PROVISOIRES (paramètres `victimes.age_*` en base) : à fixer par le juriste (PROPOSITION_MINEURS §8).
    'victimes' => [
        'age_majorite' => 18,
        'age_jeune_enfant' => 15,
    ],

    'session' => [
        // Verrouillage sur inactivité, expiration sur inactivité, durée absolue, durée du cookie « se souvenir de moi » (minutes).
        'admin' => [
            'lock_after' => 600,      // 10 min
            'lifetime' => 1800,       // 30 min
            'absolute' => 28800,      // 8 h
            'remember_minutes' => 1440, // 24 h : volontairement court, la 2FA reste exigée à chaque connexion complète
        ],
        'pair' => [
            'lock_after' => 900,      // 15 min
            'lifetime' => 3600,       // 60 min
            'absolute' => 43200,      // 12 h
            'remember_minutes' => 43200, // 30 jours
        ],
    ],

    'login' => [
        // Verrouillage progressif du compte après N échecs consécutifs : 1er palier 15 min, 2e palier 60 min.
        'echecs_avant_verrou' => 5,
        'paliers_minutes' => [15, 60],
    ],

    'inscription' => [
        // Anti-robot (D-02 : pas de service tiers) : temps minimal avant l'envoi, demandes max par IP et par heure.
        'delai_minimal_secondes' => 3,
        'max_par_heure_et_ip' => 5,
        'delai_reponse_annonce' => '48 heures ouvrées', // à valider par le client
    ],

    'engagement' => [
        // Version du texte de la charte de confidentialité du pair (tracée dans users.engagement_version).
        'version' => '2026-12-08',
    ],

    'password' => [
        // Contrôle de fuite (k-anonymat, API tierce) : à désactiver hors ligne (PASSWORD_CHECK_BREACHES=false).
        'verifier_fuites' => (bool) env('PASSWORD_CHECK_BREACHES', true),
        'longueur_min' => 12,
    ],

    /*
     * Rétention : décision client 2026-12-07 = conservation ILLIMITÉE. Valeur null = aucune purge.
     * Aucune purge automatique n'existe ni n'est activée (risque légal : voir docs/DECISIONS.md, ADR-012).
     */
    'retention' => [
        'victimes_mois' => env('RETENTION_VICTIMES_MOIS') ?: null,
        'messages_mois' => env('RETENTION_MESSAGES_MOIS') ?: null,
        'journal_acces_mois' => env('RETENTION_JOURNAL_ACCES_MOIS') ?: null,
    ],

    /*
     * Messagerie interne (chat du personnel, jamais avec la victime : D-06) et notifications (docs/instructions/NOTIFICATIONS_SYSTEMS_INSTRUCTION).
     * Aucune donnée de personne accompagnée dans une notification ni dans un e-mail (RG-032) ; les e-mails n'indiquent même pas
     * le numéro du cas (D-49).
     */
    'messagerie' => [
        'envois_par_minute' => 30,       // limite d'envoi de messages par utilisateur
        'conversations_par_heure' => 10, // limite de création de conversations par utilisateur
        'fenetre_messages' => 50,        // messages affichés d'un coup dans un fil
        'sondage_ms' => 5000,            // rythme de base de l'actualisation d'un fil visible ; ralentit seul quand rien ne change
        'sondage_max_ms' => 30000,
    ],

    'notifications' => [
        'sondage_cloche_ms' => 30000,
        'retention_lues_jours' => 90,
        'retention_non_lues_jours' => 180,
        // Rappels de cas sans suivi (commande planifiée `besypo:rappeler-cas-sans-suivi`).
        'rappel_cas_jours' => (int) env('RAPPEL_CAS_JOURS', 30),
        'rappel_intervalle_jours' => (int) env('RAPPEL_INTERVALLE_JOURS', 7),
        /*
         * Catalogue des événements. canaux = canaux proposés ; defaut = canaux actifs sans préférence enregistrée ;
         * obligatoire = non désactivable ; roles = qui reçoit l'événement (et voit la ligne dans les préférences).
         */
        'catalogue' => [
            'cas.declare' => ['libelle' => 'Nouveau cas déclaré', 'aide' => 'Un pair déclare un cas.', 'roles' => ['admin'], 'canaux' => ['base'], 'defaut' => ['base'], 'obligatoire' => false],
            'cas.resume_quotidien' => ['libelle' => 'Résumé quotidien des nouveaux cas', 'aide' => 'Un e-mail chaque matin (nombre de cas déclarés), sans aucune information sur les cas.', 'roles' => ['admin'], 'canaux' => ['mail'], 'defaut' => ['mail'], 'obligatoire' => false],
            'cas.attribue' => ['libelle' => 'Cas attribué', 'aide' => 'Un administrateur vous confie un ou plusieurs cas.', 'roles' => ['pair'], 'canaux' => ['base', 'mail'], 'defaut' => ['base', 'mail'], 'obligatoire' => false],
            'cas.clos' => ['libelle' => 'Cas terminé ou rouvert', 'aide' => 'Un cas passe à un statut final ou est rouvert par une autre personne que vous.', 'roles' => ['admin', 'pair'], 'canaux' => ['base'], 'defaut' => ['base'], 'obligatoire' => false],
            'suivi.ajoute' => ['libelle' => 'Nouveau suivi sur un de vos cas', 'aide' => 'Un administrateur ajoute un suivi à un cas dont vous êtes responsable.', 'roles' => ['pair'], 'canaux' => ['base'], 'defaut' => ['base'], 'obligatoire' => false],
            'cas.sans_consentement' => ['libelle' => 'Enregistrement sans consentement actif', 'aide' => 'Un cas ou un suivi est enregistré avec une justification, sans consentement actif.', 'roles' => ['admin'], 'canaux' => ['base', 'mail'], 'defaut' => ['base', 'mail'], 'obligatoire' => false],
            'consentement.retire' => ['libelle' => 'Consentement retiré', 'aide' => 'Une personne accompagnée retire son consentement.', 'roles' => ['admin', 'pair'], 'canaux' => ['base', 'mail'], 'defaut' => ['base', 'mail'], 'obligatoire' => false],
            'cas.rappel_sans_suivi' => ['libelle' => 'Rappel : cas sans suivi', 'aide' => 'Des cas non terminés n’ont reçu aucun suivi depuis longtemps.', 'roles' => ['admin', 'pair'], 'canaux' => ['base', 'mail'], 'defaut' => ['base', 'mail'], 'obligatoire' => false],
            'chat.message' => ['libelle' => 'Nouveau message', 'aide' => 'Vous recevez un message dans la messagerie interne. Une seule notification par conversation tant qu’elle n’est pas lue.', 'roles' => ['admin', 'pair'], 'canaux' => ['base', 'mail'], 'defaut' => ['base'], 'obligatoire' => false],
            'compte.inscription' => ['libelle' => 'Demande d’inscription', 'aide' => 'Une inscription attend votre approbation.', 'roles' => ['admin'], 'canaux' => ['base', 'mail'], 'defaut' => ['base', 'mail'], 'obligatoire' => false],
            'compte.approuve' => ['libelle' => 'Compte approuvé', 'aide' => 'Votre inscription est approuvée.', 'roles' => ['pair'], 'canaux' => ['base', 'mail'], 'defaut' => ['base', 'mail'], 'obligatoire' => false],
            'securite.connexion' => ['libelle' => 'Connexion depuis un nouvel appareil', 'aide' => 'Alerte de sécurité : ne peut pas être désactivée.', 'roles' => ['admin', 'pair'], 'canaux' => ['base', 'mail'], 'defaut' => ['base', 'mail'], 'obligatoire' => true],
        ],
    ],

    // Performance (phase 9) : filet de compression PHP pour les hébergements sans mod_deflate (désactivable si le serveur compresse).
    'performance' => [
        'compression_applicative' => (bool) env('COMPRESSION_APPLICATIVE', true),
    ],

    // Mesure d'audience Matomo auto-hébergé, chargée uniquement sur les pages publiques et après consentement.
    'analytics' => [
        'url' => env('MATOMO_URL'),
        'site_id' => env('MATOMO_SITE_ID'),
    ],
];

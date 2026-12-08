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

    // Mesure d'audience Matomo auto-hébergé, chargée uniquement sur les pages publiques et après consentement.
    'analytics' => [
        'url' => env('MATOMO_URL'),
        'site_id' => env('MATOMO_SITE_ID'),
    ],
];

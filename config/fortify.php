<?php

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'middleware' => ['web'],
    'auth_middleware' => 'auth',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'views' => true,
    'home' => '/tableau-de-bord',
    'prefix' => '',
    'domain' => null,
    'lowercase_usernames' => false,
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
    ],
    'paths' => [
        'login' => 'connexion',
        'logout' => 'deconnexion',
        'password' => [
            'request' => 'mot-de-passe-oublie',
            'reset' => 'reinitialiser-mot-de-passe/{token}',
            'email' => 'mot-de-passe-oublie',
            'update' => 'reinitialiser-mot-de-passe',
            'confirm' => 'confirmer-mot-de-passe',
            'confirmation' => 'confirmer-mot-de-passe/statut',
        ],
        'register' => null,
        'verification' => [
            'notice' => 'verification-email',
            'verify' => 'verification-email/{id}/{hash}',
            'send' => 'verification-email/envoyer',
        ],
        'user-profile-information' => [
            'update' => null,
        ],
        'user-password' => [
            'update' => null,
        ],
        'two-factor' => [
            'login' => 'double-facteur',
            'enable' => 'profil/2fa',
            'confirm' => 'profil/2fa/confirmer',
            'disable' => 'profil/2fa',
            'qr-code' => 'profil/2fa/qr-code',
            'secret-key' => 'profil/2fa/cle',
            'recovery-codes' => 'profil/2fa/codes-secours',
        ],
        'passkey' => [
            'login-options' => null,
            'login' => null,
            'confirm-options' => null,
            'confirm' => null,
            'registration-options' => null,
            'store' => null,
            'destroy' => null,
        ],
    ],
    'redirects' => [
        'login' => null,
        'logout' => null,
        'password-confirmation' => null,
        'register' => null,
        'email-verification' => null,
        'password-reset' => null,
    ],
    'passkeys' => [
        'relying_party_id' => parse_url(config('app.url'), PHP_URL_HOST),
        'allowed_origins' => [config('app.url')],
        'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', config('app.key')),
        'timeout' => 60000,
    ],
    'features' => [
        // Pas de Features::registration() : aucune inscription publique en phase 0 (phase 1 : inscription du pair en 3 étapes).
        Features::resetPasswords(),
        Features::updatePasswords(),
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],
];

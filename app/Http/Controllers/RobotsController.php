<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/** robots.txt dynamique : le sitemap est annoncé avec l'URL absolue du site ; l'espace privé est exclu. */
final class RobotsController extends Controller
{
    private const INTERDITS = [
        '/connexion', '/deconnexion', '/double-facteur', '/mot-de-passe-oublie', '/reinitialiser-mot-de-passe',
        '/verification-email', '/confirmer-mot-de-passe', '/verrouillage', '/session', '/profil',
        '/tableau-de-bord', '/admin', '/livewire', '/storage',
    ];

    public function __invoke(): Response
    {
        $lignes = ['User-agent: *', 'Allow: /$'];
        foreach (self::INTERDITS as $chemin) {
            $lignes[] = 'Disallow: '.$chemin;
        }
        $lignes[] = '';
        $lignes[] = 'Sitemap: '.route('sitemap');

        return response(implode("\n", $lignes)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}

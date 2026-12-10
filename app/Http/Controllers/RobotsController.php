<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Seo\PagesPubliques;
use Illuminate\Http\Response;

/** robots.txt dynamique : le sitemap est annoncé avec l'URL absolue du site ; l'espace privé est exclu. */
final class RobotsController extends Controller
{
    public function __invoke(): Response
    {
        $lignes = ['User-agent: *', 'Allow: /$'];
        foreach (PagesPubliques::PREFIXES_INTERDITS as $chemin) {
            $lignes[] = 'Disallow: '.$chemin;
        }
        $lignes[] = '';
        $lignes[] = 'Sitemap: '.PagesPubliques::url('sitemap');

        return response(implode("\n", $lignes)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}

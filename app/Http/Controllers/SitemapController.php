<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Seo\PagesPubliques;
use Illuminate\Http\Response;

/** Sitemap minimal : uniquement les pages publiques indexables (l'espace privé n'y figure jamais). */
final class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = PagesPubliques::urls();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url) {
            $xml .= '<url><loc>'.e($url).'</loc></url>';
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}

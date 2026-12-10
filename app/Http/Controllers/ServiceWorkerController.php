<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;

/**
 * Service worker unique (EX-PWA-02). Généré pour embarquer la version des assets compilés et la liste des fichiers
 * à précharger : il ne met en cache que des fichiers versionnés ou publics, jamais une page.
 */
final class ServiceWorkerController extends Controller
{
    public function __invoke(): Response
    {
        $manifeste = public_path('build/manifest.json');
        $version = substr(sha1((is_file($manifeste) ? (string) file_get_contents($manifeste) : 'dev').'|sw1'), 0, 12);

        $precache = ['/hors-ligne', '/images/ganho/logo-couleur-416w.webp', '/favicon.ico'];
        if (is_file($manifeste) && ! is_file(public_path('hot'))) {
            foreach (['resources/css/app.css', 'resources/fonts/Montserrat-latin-normal.woff2', 'resources/fonts/Montserrat-latin-ext-normal.woff2'] as $source) {
                $chemin = parse_url(Vite::asset($source), PHP_URL_PATH);
                if (is_string($chemin)) {
                    $precache[] = $chemin;
                }
            }
        }

        return response(view('sw', ['version' => $version, 'precache' => $precache])->render(), 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => '/',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Seo;

/**
 * Source unique des pages publiques indexables (EX-SEO-01, 03). Le sitemap, l'en-tête X-Robots-Tag et la
 * balise `meta robots` en dérivent : toute autre route est noindex.
 */
final class PagesPubliques
{
    /** Noms de routes indexables (chacune doit avoir une route GET sans paramètre). */
    public const ROUTES_INDEXABLES = ['accueil'];

    /** Routes techniques servies sans en-tête noindex (fichiers à destination des robots). */
    public const ROUTES_TECHNIQUES = ['sitemap', 'robots'];

    /** Préfixes d'URL privés ou d'authentification, exclus par robots.txt (couverture vérifiée par test). */
    public const PREFIXES_INTERDITS = [
        '/connexion', '/deconnexion', '/double-facteur', '/mot-de-passe-oublie', '/reinitialiser-mot-de-passe',
        '/confirmer-mot-de-passe', '/verification-email', '/inscription', '/en-attente-approbation', '/invitation',
        '/verrouillage', '/session', '/profil', '/tableau-de-bord', '/admin', '/pair', '/messages', '/notifications',
        '/exports', '/pieces-jointes', '/hors-ligne', '/livewire', '/storage',
    ];

    /** @return list<string> URL absolues des pages indexables. */
    public static function urls(): array
    {
        return array_map(fn (string $nom): string => self::url($nom), self::ROUTES_INDEXABLES);
    }

    public static function url(string $nomRoute): string
    {
        return self::absolue(route($nomRoute, [], false));
    }

    /** URL absolue construite sur APP_URL (jamais sur l'en-tête Host), sans double barre oblique. */
    public static function absolue(string $chemin): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($chemin, '/');
    }

    public static function estIndexable(?string $nomRoute): bool
    {
        return $nomRoute !== null && in_array($nomRoute, self::ROUTES_INDEXABLES, true);
    }
}

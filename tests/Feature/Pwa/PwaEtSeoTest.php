<?php

declare(strict_types=1);

use App\Support\Seo\DonneesStructurees;
use App\Support\Seo\PagesPubliques;
use Illuminate\Support\Facades\Route;

// Phase 9 : PWA (EX-PWA-01..04), SEO (EX-SEO-01..09), performance (EX-PER-07, 10, 12).

/** @return array<string, mixed> */
function manifeste(): array
{
    return json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
}

it('publie un manifeste PWA valide avec des icônes PNG de la bonne taille', function () {
    $m = manifeste();

    expect($m)->toMatchArray(['start_url' => '/', 'scope' => '/', 'id' => '/', 'display' => 'standalone', 'lang' => 'fr', 'prefer_related_applications' => false])
        ->and($m['name'])->toBe('BESYPO Observatoire')
        ->and($m['background_color'])->toMatch('/^#[0-9a-f]{6}$/i')
        ->and($m['theme_color'])->toMatch('/^#[0-9a-f]{6}$/i');

    $tailles = [];
    foreach ($m['icons'] as $icone) {
        expect($icone['type'])->toBe('image/png');
        $fichier = public_path(ltrim($icone['src'], '/'));
        expect(is_file($fichier))->toBeTrue();
        [$l, $h] = getimagesize($fichier);
        expect($icone['sizes'])->toBe("{$l}x{$h}");
        $tailles[$icone['sizes'].'/'.($icone['purpose'] ?? 'any')] = true;
    }
    expect($tailles)->toHaveKeys(['192x192/any', '512x512/any', '512x512/maskable']);
});

it('relie le manifeste, les icônes et la couleur du thème dans les pages publiques', function () {
    $html = $this->get('/')->getContent();

    expect($html)->toContain('rel="manifest"')->toContain('rel="apple-touch-icon"')->toContain('name="theme-color" content="rgb(11, 11, 20)"');
});

it('sert un service worker unique qui ne met jamais une page en cache', function () {
    $r = $this->get('/sw.js');
    $js = $r->getContent();

    $r->assertOk()->assertHeader('Service-Worker-Allowed', '/');
    expect($r->headers->get('Content-Type'))->toContain('javascript')
        ->and($js)->toContain("const HORS_LIGNE = '/hors-ligne'")
        ->and($js)->toContain('"/hors-ligne"')
        // Seuls les fichiers versionnés et les images publiques sont servis depuis le cache.
        ->and($js)->toContain('/^\/(build\/assets|images\/ganho)\//')
        // Une navigation passe TOUJOURS par le réseau ; le cache ne sert qu'en repli à la page hors connexion.
        ->and($js)->toContain("requete.mode === 'navigate'")
        ->and($js)->toContain("startsWith('text/html')")
        // Vidage à la déconnexion.
        ->and($js)->toContain("type === 'purge'")
        ->and($js)->not->toContain('/tableau-de-bord')->not->toContain('/admin');
});

it('versionne le service worker avec les assets compilés', function () {
    preg_match('/const VERSION = "([0-9a-f]{12})"/', $this->get('/sw.js')->getContent(), $m);

    expect($m)->toHaveCount(2);
});

it('affiche une page hors connexion publique, sans donnée de session', function () {
    $invite = $this->get('/hors-ligne');
    $invite->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $html = $invite->getContent();

    expect($html)->toContain('<html lang="fr">')->toContain('noindex')->and(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->not->toContain('csrf-token');

    $pair = pair();
    $connecte = $this->actingAs($pair)->get('/hors-ligne')->getContent();
    expect($connecte)->not->toContain((string) $pair->nom)->not->toContain((string) $pair->email)->not->toContain('data-lock-after')
        ->and($connecte)->toContain('pas connecté');
});

it('ne propose pas l\'installation sur les écrans de connexion mais la propose ailleurs', function () {
    expect($this->get('/connexion')->getContent())->not->toContain('data-testid="installer"')
        ->and($this->get('/')->getContent())->toContain('data-testid="installer"')
        ->and($this->actingAs(pair())->get('/tableau-de-bord')->getContent())->toContain('data-testid="installer"');
});

it('centralise le head SEO de la page d\'accueil : canonical absolu, Open Graph, Twitter, JSON-LD', function () {
    $html = $this->get('/')->getContent();

    expect(substr_count($html, '<title>'))->toBe(1)
        ->and(substr_count($html, 'name="description"'))->toBe(1)
        ->and($html)->toContain('<link rel="canonical" href="http://localhost/">')
        ->toContain('property="og:locale" content="fr_FR"')
        ->toContain('property="og:image" content="http://localhost/images/ganho/og-default-1200x630.png"')
        ->toContain('property="og:image:width" content="1200"')
        ->toContain('name="twitter:card" content="summary_large_image"')
        ->not->toContain('name="keywords"')
        ->not->toContain('//images')
        ->not->toContain('Reply-to');

    expect(getimagesize(public_path('images/ganho/og-default-1200x630.png'))[0])->toBe(1200);

    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m);
    $ld = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    expect($ld['@type'])->toBe('Organization')->and($ld['url'])->toBe('http://localhost/')
        ->and($ld['logo'])->toStartWith('http://localhost/images/');
});

it('n\'ajoute ni canonical, ni Open Graph, ni JSON-LD aux pages privées et d\'authentification', function (string $chemin) {
    $html = $this->actingAs(pair())->get($chemin)->getContent();

    expect($html)->toContain('content="noindex, nofollow"')
        ->not->toContain('rel="canonical"')->not->toContain('og:title')->not->toContain('ld+json');
})->with(['/tableau-de-bord', '/profil/securite']);

it('applique noindex aux pages d\'authentification et de repli', function (string $chemin) {
    $r = $this->get($chemin);

    $r->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($r->getContent())->toContain('content="noindex, nofollow"')->not->toContain('ld+json');
})->with(['/connexion', '/mot-de-passe-oublie', '/inscription', '/hors-ligne']);

it('marque le service worker noindex par en-tête', function () {
    $this->get('/sw.js')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('ne produit des données structurées que valides et inoffensives', function () {
    $fil = DonneesStructurees::filAriane([['nom' => 'Accueil', 'url' => 'https://x.test/'], ['nom' => 'Mentions', 'url' => 'https://x.test/mentions']]);
    expect($fil['@type'])->toBe('BreadcrumbList')->and($fil['itemListElement'][1]['position'])->toBe(2);

    $json = DonneesStructurees::enJson(['name' => '</script><script>alert(1)</script> & "x"']);
    expect($json)->not->toContain('</script>')->not->toContain('<');
    expect(json_decode($json, true)['name'])->toContain('alert(1)');
});

it('génère un robots.txt absolu qui exclut toutes les zones privées', function () {
    $txt = $this->get('/robots.txt')->assertOk()->getContent();

    expect($txt)->toContain('Sitemap: http://localhost/sitemap.xml')->toContain('Allow: /$');

    // Toute route GET qui n'est pas publique est couverte par un Disallow (zones privées, authentification, reprise de session…).
    $interdits = PagesPubliques::PREFIXES_INTERDITS;
    $publiques = array_merge(PagesPubliques::ROUTES_INDEXABLES, PagesPubliques::ROUTES_TECHNIQUES, ['pwa.sw', 'ignition.healthCheck', 'storage.local']);
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true) || in_array($route->getName(), $publiques, true)) {
            continue;
        }
        $chemin = '/'.ltrim($route->uri(), '/');
        if ($chemin === '/up' || str_starts_with($chemin, '/storage/') || str_starts_with($chemin, '/livewire') && false) {
            continue;
        }
        $couvert = collect($interdits)->contains(fn (string $p) => $chemin === $p || str_starts_with($chemin, $p.'/') || str_starts_with($chemin, $p));
        expect($couvert)->toBeTrue("route non couverte par robots.txt : {$chemin}");
        expect($txt)->toContain('Disallow: ');
    }
});

it('limite le sitemap aux pages indexables en URL absolue', function () {
    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
    $doc = simplexml_load_string($xml);

    $urls = [];
    foreach ($doc->url as $u) {
        $urls[] = (string) $u->loc;
    }
    expect($urls)->toBe(['http://localhost/'])->and($urls)->toBe(PagesPubliques::urls());
    foreach ($urls as $u) {
        expect($u)->not->toContain('/connexion')->not->toContain('/admin');
    }
});

it('rend indexables exactement les routes déclarées publiques', function () {
    foreach (PagesPubliques::ROUTES_INDEXABLES as $nom) {
        expect(Route::has($nom))->toBeTrue();
        $this->get(route($nom))->assertHeaderMissing('X-Robots-Tag');
    }
});

it('compresse les réponses PHP en gzip ou Brotli quand le client le demande', function () {
    $r = $this->withHeaders(['Accept-Encoding' => 'gzip'])->get('/');

    $r->assertOk()->assertHeader('Content-Encoding', 'gzip');
    $html = (string) gzdecode($r->getContent());
    expect($r->headers->get('Vary'))->toContain('Accept-Encoding')
        ->and($html)->toStartWith('<!doctype html>')->toContain('</html>')->toContain('<h1')
        ->and((int) $r->headers->get('Content-Length'))->toBe(strlen($r->getContent()))
        ->and(strlen($r->getContent()))->toBeLessThan(strlen($html) / 2);
});

it('ne compresse pas sans demande du client ni les petites réponses', function () {
    $this->get('/')->assertHeaderMissing('Content-Encoding');
    $this->withHeaders(['Accept-Encoding' => 'gzip'])->get('/robots.txt')->assertHeaderMissing('Content-Encoding');
});

it('conserve les en-têtes de sécurité sur une réponse compressée', function () {
    $this->withHeaders(['Accept-Encoding' => 'gzip'])->get('/')
        ->assertHeader('Content-Security-Policy')->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('ne marque comme immuables que les fichiers à nom haché', function () {
    $h = (string) file_get_contents(public_path('.htaccess'));

    expect(substr_count($h, 'max-age=31536000, immutable'))->toBe(1)
        ->and($h)->toContain('m#^/build/assets/#')
        ->and($h)->toContain('mod_deflate')->toContain('mod_brotli')
        ->and($h)->toContain('application/manifest+json');
});

it('tient les budgets de poids des ressources (EX-PER-07)', function () {
    $racine = public_path('build');
    $m = json_decode((string) file_get_contents($racine.'/manifest.json'), true);
    $gzip = fn (string $f): int => strlen((string) gzencode((string) file_get_contents($racine.'/'.$f), 9));

    $entree = $m['resources/js/app.js'];
    $js = $gzip($entree['file']);
    foreach ($entree['imports'] ?? [] as $cle) {
        $js += $gzip($m[$cle]['file']);
    }
    // Livewire (Alpine inclus, build compatible CSP) est servi à chaque page : il compte dans le budget initial.
    $js += strlen((string) gzencode((string) file_get_contents(base_path('vendor/livewire/livewire/dist/livewire.csp.min.js')), 9));
    $css = $gzip($m['resources/css/app.css']['file']);
    $polices = array_filter(array_keys($m), fn ($k) => str_ends_with($k, '.woff2'));

    expect($js)->toBeLessThanOrEqual(120 * 1024, "JS initial : {$js} octets gzip")
        ->and($css)->toBeLessThanOrEqual(40 * 1024, "CSS : {$css} octets gzip")
        ->and(count($polices))->toBeLessThanOrEqual(2);

    // Chart.js et SweetAlert2 restent des imports dynamiques (jamais dans le JS initial).
    expect($entree['dynamicImports'] ?? [])->not->toBeEmpty()->and($entree['imports'] ?? [])->toBeEmpty();
});

it('ne charge aucune ressource tierce sur les pages publiques, d\'authentification et hors connexion (EX-PER-12)', function (string $chemin) {
    $html = $this->get($chemin)->getContent();

    preg_match_all('#\b(?:src|href|action|content)="(https?://[^"]+)"#', $html, $m);
    foreach ($m[1] as $url) {
        // Les URL absolues autorisées sont celles du site (canonical, Open Graph, mailto exclus par le motif).
        expect(str_starts_with($url, 'http://localhost'))->toBeTrue("ressource tierce : {$url}");
    }
    expect($html)->not->toContain('fonts.googleapis')->not->toContain('cdn.');
})->with(['/', '/connexion', '/inscription', '/hors-ligne']);

it('ne charge aucune ressource tierce depuis les feuilles de style compilées', function () {
    $m = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
    $css = (string) file_get_contents(public_path('build/'.$m['resources/css/app.css']['file']));

    preg_match_all('#url\(\s*[\'"]?(https?:)?//#i', $css, $externes);
    expect($externes[0])->toBeEmpty();
});

it('précharge la police principale et dimensionne les images (CLS)', function () {
    $html = $this->get('/')->getContent();

    expect($html)->toContain('rel="preload"')->toContain('as="font"');
    preg_match_all('#<img\b[^>]*>#', $html, $imgs);
    foreach ($imgs[0] as $img) {
        expect($img)->toContain('width=')->toContain('height=')->toContain('alt=');
    }
    expect($html)->toContain('fetchpriority="high"');
});

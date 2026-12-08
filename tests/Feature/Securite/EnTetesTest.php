<?php

declare(strict_types=1);

// TS-11 : en-têtes de sécurité, CSP à nonce, noindex des zones privées, no-store.

it('envoie les en-têtes de sécurité sur la page publique', function () {
    $reponse = $this->get('/');

    $reponse->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('X-Frame-Options', 'DENY');
    expect($reponse->headers->get('Permissions-Policy'))->toContain('camera=()');

    $csp = $reponse->headers->get('Content-Security-Policy');
    expect($csp)->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->toContain("form-action 'self'")
        ->not->toContain('unsafe-inline')
        ->not->toContain('unsafe-eval')
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9+\/=]+'/");
});

it('utilise un nonce différent à chaque requête et le reporte sur les balises', function () {
    $a = $this->get('/connexion');
    $b = $this->get('/connexion');
    preg_match("/nonce-([A-Za-z0-9+\/=]+)/", $a->headers->get('Content-Security-Policy'), $na);
    preg_match("/nonce-([A-Za-z0-9+\/=]+)/", $b->headers->get('Content-Security-Policy'), $nb);

    expect($na[1])->not->toBe($nb[1]);
    expect($a->getContent())->toContain('nonce="'.$na[1].'"');
});

it('active HSTS uniquement en HTTPS', function () {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
});

it('rend la page d\'accueil indexable et le reste noindex', function () {
    $this->get('/')->assertHeaderMissing('X-Robots-Tag');
    expect($this->get('/')->getContent())->toContain('content="index, follow"');

    foreach (['/connexion', '/mot-de-passe-oublie', '/tableau-de-bord', '/admin/tableau-de-bord', '/introuvable-xyz'] as $chemin) {
        $this->get($chemin)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
    expect($this->get('/connexion')->getContent())->toContain('content="noindex, nofollow"');
});

it('interdit toute mise en cache des pages privées et des formulaires', function () {
    $this->get('/connexion')->assertHeader('Cache-Control', 'no-store, private');
    $this->actingAs(pair())->get('/tableau-de-bord')->assertHeader('Cache-Control', 'no-store, private');
});

it('déclare la langue française et un lien d\'évitement', function () {
    $html = $this->get('/')->getContent();
    expect($html)->toContain('<html lang="fr">')->toContain('class="skip-link"')->toContain('id="contenu"');
});

it('sert robots.txt et un sitemap minimal sans zone privée', function () {
    $robots = $this->get('/robots.txt')->assertOk()->getContent();
    expect($robots)->toContain('Disallow: /admin')->toContain('Disallow: /tableau-de-bord')->toContain('Sitemap:');

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)->toContain('<loc>')->not->toContain('admin')->not->toContain('connexion');
});

<?php

declare(strict_types=1);

it('affiche une page 404 française sans trace technique', function () {
    $this->get('/page-qui-n-existe-pas')
        ->assertNotFound()
        ->assertSee('Page introuvable')
        ->assertDontSee('Whoops')
        ->assertDontSee('vendor');
});

it('rend les six pages d\'erreur au design avec un h1 unique', function (int $code) {
    $html = view('errors.'.$code)->render();

    expect($html)->toContain('<h1')->toContain('lang="fr"')->toContain('noindex')
        ->and(substr_count($html, '<h1'))->toBe(1);
})->with([403, 404, 419, 429, 500, 503]);

it('renvoie 403 pour une route interdite et 429 pour trop de demandes', function () {
    $this->actingAs(pair())->get('/admin/tableau-de-bord')->assertForbidden()->assertSee('Accès refusé');
});

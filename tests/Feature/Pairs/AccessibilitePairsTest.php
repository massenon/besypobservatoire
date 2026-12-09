<?php

declare(strict_types=1);

use App\Livewire\Admin\Pairs\Fiche;
use App\Livewire\Admin\Pairs\Formulaire;
use App\Models\Cas;
use App\Models\Victime;
use Livewire\Livewire;

// Contrôles d'accessibilité et de structure de page statiques sur les écrans de la phase 3.

function nonEtiquetes(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xp = new DOMXPath($dom);
    $labels = [];
    foreach ($xp->query('//label[@for]') as $l) {
        $labels[] = $l->getAttribute('for');
    }
    $manques = [];
    foreach ($xp->query('//input[not(@type="hidden") and not(@type="submit")]|//select|//textarea') as $c) {
        $id = $c->getAttribute('id');
        if ($xp->query('ancestor::label', $c)->length === 0 && ($id === '' || ! in_array($id, $labels, true)) && $c->getAttribute('aria-label') === '') {
            $manques[] = $c->getAttribute('name') ?: $id ?: $c->getAttribute('wire:model.live');
        }
    }

    return $manques;
}

it('respecte la structure de page : un h1, fil d\'Ariane, champs étiquetés, tableaux légendés, pas de style en ligne', function (string $chemin) {
    $cible = pair();
    Victime::factory()->pourPair($cible)->create();
    $this->actingAs(admin());
    $chemin = str_replace('{ulid}', $cible->ulid, $chemin);

    $html = $this->get($chemin)->assertOk()->getContent();
    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('class="breadcrumb')->toContain('<meta name="robots" content="noindex, nofollow">')->toContain('<html lang="fr">')
        ->and(nonEtiquetes($html))->toBe([])
        ->and($html)->not->toContain(' style="');
})->with(['/admin/pairs', '/admin/pairs/nouveau', '/admin/pairs/{ulid}', '/admin/pairs/{ulid}/modifier', '/admin/parametres']);

it('légende les tableaux et expose le tri et les onglets aux technologies d\'assistance', function () {
    $this->actingAs(admin());
    $p = pair();
    $v = Victime::factory()->pourPair($p)->create();
    Cas::factory()->pourVictime($v)->create();

    $liste = $this->get('/admin/pairs')->getContent();
    expect($liste)->toContain('<caption class="sr-only">')->toContain('aria-sort="ascending"')->toContain('aria-label="Sélectionner tous les pairs de la page"');

    foreach (['victimes', 'cas', 'activite'] as $onglet) {
        $html = Livewire::test(Fiche::class, ['pair' => $p->ulid])->call('choisirOnglet', $onglet)->html();
        expect($html)->toContain('role="tablist"')->toContain('role="tabpanel"')->toContain('aria-selected="true"');
    }
});

it('relie le message d\'erreur au champ du formulaire de pair', function () {
    $this->actingAs(admin());
    $html = Livewire::test(Formulaire::class)->call('enregistrer')->html();
    expect($html)->toContain('aria-invalid="true"')->toContain('aria-describedby="f-form.prenom-err"')->toContain('id="f-form.prenom-err"');
});

it('place les confirmations en SweetAlert2 (data-swal) avec titre et texte, jamais en dialog ni en action directe', function () {
    $this->actingAs(admin());
    $p = pair();
    $html = Livewire::test(Fiche::class, ['pair' => $p->ulid])->html();
    expect($html)->toContain('data-swal=')->toContain('Suspendre le compte de')->not->toContain('<dialog')->not->toContain("wire:click=\"demander('suspendre')\"");
});

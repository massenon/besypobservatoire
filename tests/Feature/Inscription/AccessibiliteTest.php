<?php

declare(strict_types=1);

use App\Livewire\Auth\Inscription;
use Livewire\Livewire;

// Contrôles d'accessibilité statiques sur les écrans de la phase 1 (le parcours clavier est vérifié dans Chrome).

/** @return list<string> identifiants des champs sans <label for> */
function champsSansLabel(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xp = new DOMXPath($dom);
    $labels = [];
    foreach ($xp->query('//label[@for]') as $l) {
        $labels[] = $l->getAttribute('for');
    }
    $manques = [];
    foreach ($xp->query('//input[not(@type="hidden") and not(@type="submit")]|//select|//textarea') as $champ) {
        $id = $champ->getAttribute('id');
        $dansLabel = $xp->query('ancestor::label', $champ)->length > 0;
        if (! $dansLabel && ($id === '' || ! in_array($id, $labels, true)) && $champ->getAttribute('aria-label') === '') {
            $manques[] = $champ->getAttribute('name') ?: $id;
        }
    }

    return $manques;
}

it('donne un label à chaque champ des pages publiques d\'authentification', function (string $chemin) {
    $html = $this->get($chemin)->assertOk()->getContent();

    expect(champsSansLabel($html))->toBe([]);
    expect(substr_count($html, '<h1'))->toBe(1);
    expect($html)->toContain('<meta name="robots" content="noindex, nofollow">')->toContain('<html lang="fr">')->toContain('class="skip-link"');
})->with(['/connexion', '/inscription', '/verification-email', '/en-attente-approbation', '/mot-de-passe-oublie']);

it('étiquette les champs de chaque étape de l\'inscription et relie les erreurs aux champs', function () {
    $t = Livewire::test(Inscription::class)->call('suivant');
    $html = $t->html();
    expect(champsSansLabel($html))->toBe([]);
    expect($html)->toContain('aria-invalid="true"')->toContain('aria-describedby="f-prenom-err"')->toContain('id="f-prenom-err"');

    $t->set('prenom', 'Awa')->set('nom', 'Test')->set('ville', 'Cotonou')->call('suivant');
    expect(champsSansLabel($t->html()))->toBe([]);
    expect($t->html())->toContain('autocomplete="new-password"')->toContain('autocomplete="email"');
});

it('annonce la progression aux lecteurs d\'écran et marque l\'étape courante', function () {
    $html = Livewire::test(Inscription::class)->html();

    expect($html)->toContain('role="status"')->toContain('aria-live="polite"')->toContain('aria-current="step"')->toContain('Étape 1 sur 3');
});

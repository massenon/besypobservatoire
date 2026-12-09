<?php

declare(strict_types=1);

use App\Support\Confirmation as C;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;

it('fabrique une configuration de fenêtre complète et sans valeur vide', function () {
    $cfg = C::fenetre('Titre', 'Texte', 'Valider', 'executer', ['x'], true, [C::zone('motif', 'Motif', true), C::comprends()], [C::fenetre('Suite', 't', 'ok')]);
    expect($cfg)->toMatchArray(['titre' => 'Titre', 'confirmer' => 'Valider', 'appel' => 'executer', 'args' => ['x'], 'danger' => true])
        ->and($cfg['champs'])->toHaveCount(2)->and($cfg['champs'][0]['requis'])->toBeTrue()->and($cfg['suite'])->toHaveCount(1);
    expect(C::fenetre('T', 'x', 'ok'))->not->toHaveKey('champs')->not->toHaveKey('suite');
});

it('échappe les textes dans l\'attribut data-swal (aucune injection HTML)', function () {
    $html = Blade::render('<x-ui.confirm-btn :config="$c" class="bp-btn">Go</x-ui.confirm-btn>', ['c' => C::fenetre('"><script>alert(1)</script>', '<img src=x onerror=alert(1)>', 'OK')]);
    expect($html)->not->toContain('<script>')->not->toContain('<img')->toContain('data-swal="')->toContain('type="button"');
    expect(Blade::render('<x-ui.confirm-btn submit :config="$c">Go</x-ui.confirm-btn>', ['c' => C::fenetre('t', 'x', 'ok')]))->toContain('type="submit"');
});

it('n\'utilise ni alert() ni confirm() natifs ni window.confirm dans le code', function () {
    $fichiers = [...File::allFiles(resource_path('js')), ...File::allFiles(resource_path('views')), ...File::allFiles(app_path())];
    foreach ($fichiers as $f) {
        expect(preg_match('/(?<![\w.])(alert|confirm)\s*\(|window\.(alert|confirm)/', File::get($f->getPathname())))->toBe(0, $f->getPathname());
    }
});

it('place chaque suppression ou action sensible derrière une confirmation SweetAlert2 (aucun wire:click direct)', function () {
    $sensibles = '/wire:click="[^"]*(supprimer|archiver|suspendre|reaffecter|reinitialiser-2fa|retirer|restaurer|basculer|activer)\b/';
    foreach (File::allFiles(resource_path('views/livewire')) as $f) {
        expect(preg_match($sensibles, File::get($f->getPathname())))->toBe(0, $f->getPathname());
    }
});

it('compile toutes les vues Blade (aucune erreur de syntaxe dans les configurations de confirmation)', function () {
    expect(Artisan::call('view:cache'))->toBe(0);
    Artisan::call('view:clear');
});

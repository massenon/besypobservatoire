<?php

declare(strict_types=1);

use App\Domain\Enums\FinaliteStatut;
use App\Domain\Enums\StatutCas;
use App\Domain\Rules\TransitionsStatutCas;

// TU-01 : toutes les transitions de la machine d'états (RG-022, D-44).
it('autorise exactement les transitions du cycle de vie', function () {
    $finaux = ['clos', 'perdu_de_vue', 'abandonne'];
    $permises = [
        'ouvert' => ['en_cours', 'en_attente', 'oriente', ...$finaux],
        'en_cours' => ['transmis', 'en_attente', 'oriente', ...$finaux],
        'en_attente' => ['en_cours', 'oriente', ...$finaux],
        'oriente' => ['en_cours', 'en_attente', ...$finaux],
        'transmis' => $finaux,
        'clos' => ['en_cours'],
        'perdu_de_vue' => ['en_cours'],
        'abandonne' => ['en_cours'],
    ];
    expect(count(StatutCas::cases()))->toBe(8);
    foreach (StatutCas::cases() as $de) {
        foreach (StatutCas::cases() as $vers) {
            expect(TransitionsStatutCas::permise($de, $vers))->toBe(in_array($vers->value, $permises[$de->value], true), "{$de->value} -> {$vers->value}");
        }
    }
});

it('ne permet jamais de rester dans le même statut ni de revenir à ouvert', function () {
    foreach (StatutCas::cases() as $statut) {
        expect(TransitionsStatutCas::permise($statut, $statut))->toBeFalse()
            ->and(TransitionsStatutCas::permise($statut, StatutCas::Ouvert))->toBeFalse();
    }
});

it('déclare finaux clos, perdu de vue et abandonné, intermédiaires les autres', function () {
    expect(array_map(fn (StatutCas $s) => $s->value, StatutCas::finaux()))->toBe(['perdu_de_vue', 'abandonne', 'clos'])
        ->and(StatutCas::EnAttente->finalite())->toBe(FinaliteStatut::Intermediaire)
        ->and(StatutCas::Oriente->estFinal())->toBeFalse()
        ->and(StatutCas::Abandonne->estFinal())->toBeTrue()
        ->and(StatutCas::valeursNonFinales())->toBe(['ouvert', 'en_attente', 'en_cours', 'transmis', 'oriente']);
});

it('identifie la réouverture et exige un motif pour entrer dans un statut final et pour rouvrir seulement', function () {
    foreach (StatutCas::finaux() as $final) {
        expect(TransitionsStatutCas::estReouverture($final, StatutCas::EnCours))->toBeTrue()
            ->and(TransitionsStatutCas::motifObligatoire($final, StatutCas::EnCours))->toBeTrue()
            ->and(TransitionsStatutCas::motifObligatoire(StatutCas::EnCours, $final))->toBeTrue();
    }
    expect(TransitionsStatutCas::estReouverture(StatutCas::Ouvert, StatutCas::EnCours))->toBeFalse()
        ->and(TransitionsStatutCas::motifObligatoire(StatutCas::Ouvert, StatutCas::EnCours))->toBeFalse()
        ->and(TransitionsStatutCas::motifObligatoire(StatutCas::EnCours, StatutCas::Transmis))->toBeFalse()
        ->and(TransitionsStatutCas::motifObligatoire(StatutCas::EnCours, StatutCas::EnAttente))->toBeFalse()
        ->and(TransitionsStatutCas::motifObligatoire(StatutCas::EnAttente, StatutCas::EnCours))->toBeFalse();
});

it('donne à chaque statut un libellé, une icône et une classe de badge distincts', function () {
    $icones = array_map(fn (StatutCas $s) => $s->icone(), StatutCas::cases());
    $classes = array_map(fn (StatutCas $s) => $s->classeBadge(), StatutCas::cases());
    expect(array_unique($icones))->toHaveCount(8)->and(array_unique($classes))->toHaveCount(8);
    foreach (StatutCas::cases() as $s) {
        expect($s->libelle())->not->toBe('')->and($s->libelleAction())->not->toBe('')->and($s->descriptionAction())->not->toBe('');
    }
});

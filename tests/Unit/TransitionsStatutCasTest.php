<?php

declare(strict_types=1);

use App\Domain\Enums\StatutCas;
use App\Domain\Rules\TransitionsStatutCas;

// TU-01 : toutes les transitions de la machine d'états (RG-022).
it('autorise exactement les transitions du cycle de vie', function () {
    $permises = [
        'ouvert' => ['en_cours', 'clos'],
        'en_cours' => ['transmis', 'clos'],
        'transmis' => ['clos'],
        'clos' => ['en_cours'],
    ];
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

it('identifie la réouverture et exige un motif pour clore et rouvrir seulement', function () {
    expect(TransitionsStatutCas::estReouverture(StatutCas::Clos, StatutCas::EnCours))->toBeTrue()
        ->and(TransitionsStatutCas::estReouverture(StatutCas::Ouvert, StatutCas::EnCours))->toBeFalse()
        ->and(TransitionsStatutCas::motifObligatoire(StatutCas::EnCours, StatutCas::Clos))->toBeTrue()
        ->and(TransitionsStatutCas::motifObligatoire(StatutCas::Clos, StatutCas::EnCours))->toBeTrue()
        ->and(TransitionsStatutCas::motifObligatoire(StatutCas::Ouvert, StatutCas::EnCours))->toBeFalse()
        ->and(TransitionsStatutCas::motifObligatoire(StatutCas::EnCours, StatutCas::Transmis))->toBeFalse();
});

<?php

declare(strict_types=1);

use App\Domain\Enums\TrancheAge;
use App\Domain\Rules\CalculTrancheAge;

it('classe par tranche d\'âge selon des seuils paramétrables', function () {
    $maintenant = new DateTimeImmutable('2026-12-08');
    $regle = new CalculTrancheAge;

    expect($regle->depuis(new DateTimeImmutable('2020-01-01'), $maintenant))->toBe(TrancheAge::Moins15)
        ->and($regle->depuis(new DateTimeImmutable('2011-12-09'), $maintenant))->toBe(TrancheAge::Moins15)
        ->and($regle->depuis(new DateTimeImmutable('2011-12-08'), $maintenant))->toBe(TrancheAge::De15A17)
        ->and($regle->depuis(new DateTimeImmutable('2008-12-09'), $maintenant))->toBe(TrancheAge::De15A17)
        ->and($regle->depuis(new DateTimeImmutable('2008-12-08'), $maintenant))->toBe(TrancheAge::Majeur)
        ->and($regle->depuis(null, $maintenant))->toBe(TrancheAge::NonPrecise)
        ->and($regle->depuis(new DateTimeImmutable('2030-01-01'), $maintenant))->toBe(TrancheAge::NonPrecise)
        ->and((new CalculTrancheAge(21, 15))->depuis(new DateTimeImmutable('2008-12-08'), $maintenant))->toBe(TrancheAge::De15A17);
});

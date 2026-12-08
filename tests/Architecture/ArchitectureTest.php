<?php

declare(strict_types=1);

// EX-ARC-01 : couches Domain / Actions / Services / Livewire / Policies respectées ; hygiène du code.

arch('le domaine est du PHP pur')
    ->expect('App\Domain')
    ->not->toUse(['Illuminate', 'Livewire', 'App\Models', 'App\Http', 'App\Livewire', 'Spatie']);

arch('les actions ne dépendent ni de Livewire ni de la requête HTTP')
    ->expect('App\Actions')
    ->not->toUse(['Livewire', 'Illuminate\Http\Request', 'App\Livewire']);

arch('les services ne dépendent pas de Livewire')
    ->expect('App\Services')
    ->not->toUse(['Livewire', 'App\Livewire']);

arch('les modèles ne dépendent pas de Livewire ni des contrôleurs')
    ->expect('App\Models')
    ->not->toUse(['Livewire', 'App\Livewire', 'App\Http']);

arch('les composants Livewire ne font pas de SQL brut')
    ->expect('App\Livewire')
    ->not->toUse(['Illuminate\Support\Facades\DB']);

arch('aucune fonction de débogage dans le code applicatif')
    ->expect(['dd', 'dump', 'var_dump', 'ray', 'die', 'exit'])
    ->not->toBeUsed();

arch('les enums du domaine sont des enums')
    ->expect('App\Domain\Enums')
    ->toBeEnums();

arch('les fichiers applicatifs déclarent strict_types')
    ->expect('App')
    ->toUseStrictTypes();

arch('les middlewares sont finaux')
    ->expect('App\Http\Middleware')
    ->toBeFinal();

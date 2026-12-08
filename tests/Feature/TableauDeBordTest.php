<?php

declare(strict_types=1);

use App\Livewire\Partage\TableauDeBord;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

it('affiche le tableau de bord Livewire d\'un pair avec un seul h1', function () {
    $pair = pair();

    $reponse = $this->actingAs($pair)->get('/tableau-de-bord')->assertOk();
    $html = $reponse->getContent();

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('Bonjour '.e($pair->prenom))
        ->and(substr_count($html, '<main'))->toBe(1)
        ->and($html)->toContain('aria-label="Navigation principale"')
        ->and($html)->toContain('wire:navigate')
        ->and($html)->toContain('<meta name="robots" content="noindex, nofollow">');
    Livewire::actingAs($pair)->test(TableauDeBord::class)->assertSee('Masquage rapide');
});

it('refuse le composant à un utilisateur sans permission', function () {
    $user = User::factory()->create();
    $this->seed(RolesAndPermissionsSeeder::class);

    Livewire::actingAs($user)->test(TableauDeBord::class)->assertForbidden();
});

it('n\'expose aucun identifiant séquentiel : clé de route = ulid', function () {
    $user = pair();

    expect($user->getRouteKeyName())->toBe('ulid')->and(strlen($user->ulid))->toBe(26);
});

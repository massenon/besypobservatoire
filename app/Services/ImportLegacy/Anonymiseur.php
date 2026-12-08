<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy;

use Faker\Factory;
use Faker\Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Remplace les données personnelles par des valeurs fictives, de façon DÉTERMINISTE : la graine dérive de la table et de
 * l'identifiant legacy, donc deux exécutions donnent exactement les mêmes sorties (idempotence, rapports comparables).
 * Les dates, genre, catégories, types, villes, associations et ordres ne sont jamais modifiés (BASE_DE_DONNEES §10.5).
 */
final class Anonymiseur
{
    private ?Generator $faker = null;

    public function prenom(string $table, int $id): string
    {
        return $this->graine($table, $id)->firstName();
    }

    public function nom(string $table, int $id): string
    {
        return $this->graine($table, $id.'n')->lastName();
    }

    /** Toujours unique grâce à l'identifiant legacy, et toujours en `.invalid`. */
    public function email(string $table, int $id): string
    {
        return Str::slug($this->prenom($table, $id).'.'.$this->nom($table, $id), '.').'.'.$id.'@exemple.invalid';
    }

    public function telephone(string $table, int $id): string
    {
        return '+229'.str_pad((string) (990000000 + $id), 10, '0', STR_PAD_LEFT);
    }

    public function adresse(string $table, int $id): string
    {
        return $this->graine($table, $id.'a')->streetAddress();
    }

    /** Année de naissance conservée à ±1 an, jamais dans le futur. */
    public function dateNaissance(string $table, int $id, Carbon $vraie): Carbon
    {
        $decalage = $this->graine($table, $id.'d')->numberBetween(-1, 1);
        $date = $vraie->copy()->addYears($decalage)->addDays($this->graine($table, $id.'j')->numberBetween(-20, 20));

        return $date->isFuture() ? $vraie->copy()->subDay() : $date;
    }

    /** Texte neutre de longueur comparable à l'original (borné). */
    public function texte(string $table, int|string $id, int $longueur): string
    {
        $cible = max(20, min($longueur, 600));

        return Str::limit($this->graine($table, $id.'t')->text(max(5, $cible)), $cible, '');
    }

    public function texteJournal(): string
    {
        return 'Action historique';
    }

    private function graine(string $table, int|string $cle): Generator
    {
        if ($this->faker === null) {
            if (! class_exists(Factory::class)) {
                throw new RuntimeException('L\'anonymisation exige fakerphp/faker (dépendance de développement) : installez les dépendances de développement.');
            }
            $this->faker = Factory::create('fr_FR');
        }
        $this->faker->seed(crc32($table.':'.$cle));

        return $this->faker;
    }
}

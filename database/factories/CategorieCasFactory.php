<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CategorieCas;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<CategorieCas> */
class CategorieCasFactory extends Factory
{
    protected $model = CategorieCas::class;

    public function definition(): array
    {
        $libelle = ucfirst(fake()->unique()->words(2, true)).' '.Str::random(4);

        return ['libelle' => $libelle, 'slug' => Str::slug($libelle), 'actif' => true, 'ordre' => 0];
    }

    public function inactif(): static
    {
        return $this->state(fn () => ['actif' => false]);
    }
}

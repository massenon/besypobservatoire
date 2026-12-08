<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\Genre;
use App\Domain\Enums\TrancheAge;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Victime entièrement synthétique (noms fictifs, domaine .invalid) : jamais de donnée réelle.
 *
 * @extends Factory<Victime>
 */
class VictimeFactory extends Factory
{
    protected $model = Victime::class;

    public function definition(): array
    {
        return [
            'pair_referent_id' => User::factory(),
            'prenom' => fake()->firstName(),
            'nom' => fake()->lastName(),
            'genre' => fake()->randomElement([Genre::Masculin, Genre::Feminin]),
            'date_naissance' => fake()->dateTimeBetween('-60 years', '-20 years')->format('Y-m-d'),
            'telephone' => '+2290'.fake()->numerify('#########'),
            'email' => fake()->unique()->userName().'@exemple.invalid',
            'pays' => 'Bénin',
            'ville' => fake()->randomElement(['Cotonou', 'Porto-Novo', 'Parakou', 'Abomey-Calavi']),
            'consentement_actif' => true,
        ];
    }

    public function mineure(): static
    {
        return $this->state(fn () => [
            'date_naissance' => now()->subYears(16)->format('Y-m-d'),
            'tranche_age' => TrancheAge::De15A17,
        ]);
    }

    public function pourPair(User $pair): static
    {
        return $this->state(fn () => ['pair_referent_id' => $pair->id]);
    }
}

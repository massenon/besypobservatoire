<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\StatutCas;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Cas> */
class CasFactory extends Factory
{
    protected $model = Cas::class;

    public function definition(): array
    {
        return [
            'victime_id' => Victime::factory(),
            'pair_responsable_id' => User::factory(),
            'categorie_id' => CategorieCas::factory(),
            'type_violence_id' => TypeViolence::factory(),
            'statut' => StatutCas::Ouvert,
            'date_faits' => fake()->dateTimeBetween('-2 years', '-1 day')->format('Y-m-d'),
            'lieu' => fake()->city(),
            'recit' => 'Récit synthétique de test. '.fake()->sentence(12),
            'ouvert_le' => now(),
        ];
    }

    public function clos(): static
    {
        return $this->avecStatut(StatutCas::Clos);
    }

    /** Cas au statut donné ; la date de clôture suit la finalité du statut. */
    public function avecStatut(StatutCas $statut): static
    {
        return $this->state(fn () => ['statut' => $statut, 'clos_le' => $statut->estFinal() ? now() : null]);
    }

    public function pourVictime(Victime $victime): static
    {
        return $this->state(fn () => ['victime_id' => $victime->id, 'pair_responsable_id' => $victime->pair_referent_id]);
    }
}

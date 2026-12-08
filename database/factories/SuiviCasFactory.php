<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Cas;
use App\Models\SuiviCas;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SuiviCas> */
class SuiviCasFactory extends Factory
{
    protected $model = SuiviCas::class;

    public function definition(): array
    {
        return [
            'cas_id' => Cas::factory(),
            'auteur_id' => User::factory(),
            'date_suivi' => now(),
            'qualification' => 'Écoute',
            'action' => 'Action synthétique de test.',
            'suivi' => 'Suivi synthétique de test.',
        ];
    }
}

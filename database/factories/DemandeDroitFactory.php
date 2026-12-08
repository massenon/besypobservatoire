<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\StatutDroit;
use App\Domain\Enums\TypeDroit;
use App\Models\DemandeDroit;
use App\Models\Victime;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DemandeDroit> */
class DemandeDroitFactory extends Factory
{
    protected $model = DemandeDroit::class;

    public function definition(): array
    {
        return ['victime_id' => Victime::factory(), 'type' => TypeDroit::Acces, 'statut' => StatutDroit::Recue];
    }
}

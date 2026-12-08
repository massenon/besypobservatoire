<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\SourceConsentement;
use App\Models\Consentement;
use App\Models\TexteConsentement;
use App\Models\Victime;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Consentement> */
class ConsentementFactory extends Factory
{
    protected $model = Consentement::class;

    public function definition(): array
    {
        return [
            'victime_id' => Victime::factory(),
            'texte_id' => TexteConsentement::factory(),
            'accorde' => true,
            'moyen_recueil' => MoyenRecueil::Ecrit,
            'source' => SourceConsentement::Application,
            'recueilli_le' => now(),
        ];
    }
}

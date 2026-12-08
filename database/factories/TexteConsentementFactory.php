<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\TypeTexteConsentement;
use App\Models\TexteConsentement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TexteConsentement> */
class TexteConsentementFactory extends Factory
{
    protected $model = TexteConsentement::class;

    public function definition(): array
    {
        return [
            'version' => 'v'.fake()->unique()->numerify('####'),
            'type' => TypeTexteConsentement::Standard,
            'contenu' => 'Texte de consentement synthétique de test.',
            'publie_le' => now(),
            'actif' => true,
        ];
    }
}

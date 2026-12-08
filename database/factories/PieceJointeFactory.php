<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\TypePieceJointe;
use App\Models\PieceJointe;
use App\Models\Victime;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PieceJointe> */
class PieceJointeFactory extends Factory
{
    protected $model = PieceJointe::class;

    public function definition(): array
    {
        return [
            'attachable_type' => 'victime',
            'attachable_id' => Victime::factory(),
            'nom_original' => 'document-test.pdf',
            'chemin' => 'pieces/'.Str::ulid().'.pdf',
            'mime' => 'application/pdf',
            'taille' => 1024,
            'sha256' => hash('sha256', Str::random(16)),
            'type' => TypePieceJointe::Document,
        ];
    }
}

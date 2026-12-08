<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\StatutUtilisateur;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'ulid' => (string) Str::ulid(),
            'prenom' => fake()->firstName(),
            'nom' => fake()->lastName(),
            'email' => fake()->unique()->userName().'@besypo.invalid',
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make(Str::password(24)),
            'statut' => StatutUtilisateur::Actif,
            'remember_token' => Str::random(10),
        ];
    }

    public function nonVerifie(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function statut(StatutUtilisateur $statut): static
    {
        return $this->state(fn () => ['statut' => $statut]);
    }

    public function avecDoubleFacteur(): static
    {
        return $this->state(fn () => [
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['code-1', 'code-2'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}

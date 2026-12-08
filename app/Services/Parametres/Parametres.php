<?php

declare(strict_types=1);

namespace App\Services\Parametres;

use App\Domain\Enums\TypeParametre;
use App\Models\Parametre;
use Illuminate\Support\Facades\Cache;

/**
 * Accès typé à la table `parametres` (valeurs modifiables par l'admin, jamais de secret).
 * Toute la table (une trentaine de lignes) est lue d'un coup, mémoïsée pour la requête et mise en cache 5 minutes ;
 * `definir()` invalide le cache : un changement s'applique sans redéploiement.
 */
final class Parametres
{
    private const CLE_CACHE = 'parametres.tous';

    /** @var array<string, ?string>|null */
    private ?array $memo = null;

    public function texte(string $cle, ?string $defaut = null): ?string
    {
        $valeur = $this->toutes()[$cle] ?? null;

        return $valeur ?? $defaut;
    }

    public function entier(string $cle, ?int $defaut = null): ?int
    {
        $valeur = $this->toutes()[$cle] ?? null;

        return $valeur === null || $valeur === '' ? $defaut : (int) $valeur;
    }

    public function booleen(string $cle, bool $defaut = false): bool
    {
        $valeur = $this->toutes()[$cle] ?? null;

        return $valeur === null ? $defaut : filter_var($valeur, FILTER_VALIDATE_BOOLEAN);
    }

    public function definir(string $cle, string $groupe, ?string $valeur, TypeParametre $type = TypeParametre::Texte, ?int $parId = null): void
    {
        Parametre::query()->updateOrInsert(
            ['cle' => $cle],
            ['groupe' => $groupe, 'valeur' => $valeur, 'type' => $type->value, 'chiffre' => false, 'updated_by_id' => $parId, 'updated_at' => now()],
        );
        $this->oublier();
    }

    public function oublier(): void
    {
        $this->memo = null;
        Cache::forget(self::CLE_CACHE);
    }

    /** @return array<string, ?string> */
    private function toutes(): array
    {
        return $this->memo ??= Cache::remember(self::CLE_CACHE, 300, fn (): array => Parametre::query()->pluck('valeur', 'cle')->all());
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Parametres;

use App\Domain\Enums\TypeParametre;
use App\Models\Parametre;

/** Accès typé à la table `parametres` (valeurs modifiables par l'admin). Mémoïsé le temps de la requête. */
final class Parametres
{
    /** @var array<string, Parametre|null> */
    private array $memo = [];

    public function texte(string $cle, ?string $defaut = null): ?string
    {
        $ligne = $this->ligne($cle);

        return $ligne === null ? $defaut : ($ligne->valeur ?? $defaut);
    }

    public function entier(string $cle, ?int $defaut = null): ?int
    {
        $valeur = $this->ligne($cle)?->valeur;

        return $valeur === null || $valeur === '' ? $defaut : (int) $valeur;
    }

    public function booleen(string $cle, bool $defaut = false): bool
    {
        $valeur = $this->ligne($cle)?->valeur;

        return $valeur === null ? $defaut : filter_var($valeur, FILTER_VALIDATE_BOOLEAN);
    }

    public function definir(string $cle, string $groupe, ?string $valeur, TypeParametre $type = TypeParametre::Texte, ?int $parId = null): void
    {
        Parametre::query()->updateOrInsert(
            ['cle' => $cle],
            ['groupe' => $groupe, 'valeur' => $valeur, 'type' => $type->value, 'chiffre' => false, 'updated_by_id' => $parId, 'updated_at' => now()],
        );
        unset($this->memo[$cle]);
    }

    private function ligne(string $cle): ?Parametre
    {
        if (! array_key_exists($cle, $this->memo)) {
            $this->memo[$cle] = Parametre::query()->find($cle);
        }

        return $this->memo[$cle];
    }
}

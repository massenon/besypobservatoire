<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Models\CategorieCas;

final class CategorieImporteur extends ReferentielImporteur
{
    public function table(): string
    {
        return 'category';
    }

    protected function suffixe(): string
    {
        return 'category';
    }

    protected function modele(): string
    {
        return CategorieCas::class;
    }
}

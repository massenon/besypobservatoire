<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Models\TypeViolence;

final class TypeViolenceImporteur extends ReferentielImporteur
{
    public function table(): string
    {
        return 'violence_type';
    }

    protected function suffixe(): string
    {
        return 'violence_type';
    }

    protected function modele(): string
    {
        return TypeViolence::class;
    }
}

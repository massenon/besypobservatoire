<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Nature d'une pièce jointe. */
enum TypePieceJointe: string
{
    case Photo = 'photo';
    case Document = 'document';

    public function libelle(): string
    {
        return match ($this) {
            self::Photo => 'Photo',
            self::Document => 'Document',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Type de conversation : chat INTERNE au personnel (D-06). archive_victime = historique importé uniquement. */
enum TypeConversation: string
{
    case Interne = 'interne';
    case Cas = 'cas';
    case ArchiveVictime = 'archive_victime';

    public function libelle(): string
    {
        return match ($this) {
            self::Interne => 'Interne',
            self::Cas => 'Liée à un cas',
            self::ArchiveVictime => 'Archive importée',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Formats d'export (RG-034). */
enum FormatExport: string
{
    case Xlsx = 'xlsx';
    case Csv = 'csv';
    case Pdf = 'pdf';

    public function libelle(): string
    {
        return match ($this) {
            self::Xlsx => 'Excel (XLSX)',
            self::Csv => 'CSV',
            self::Pdf => 'PDF',
        };
    }
}

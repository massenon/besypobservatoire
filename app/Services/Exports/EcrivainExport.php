<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Domain\Enums\FormatExport;
use App\Domain\Exceptions\ExportRefuse;
use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Options as OptionsCsv;
use OpenSpout\Writer\CSV\Writer as WriterCsv;
use OpenSpout\Writer\XLSX\Writer as WriterXlsx;

/**
 * Écrit une source dans un fichier. CSV et XLSX sont écrits EN FLUX ligne à ligne (OpenSpout) : la mémoire ne croît pas avec le nombre
 * de lignes (50 000 lignes testées). Le PDF est réservé aux tableaux courts (rapports). Toute cellule texte susceptible d'être lue comme
 * une formule par un tableur (= + - @ tabulation retour) est neutralisée (injection de formule).
 */
final class EcrivainExport
{
    public const PDF_LIGNES_MAX = 500;

    /** @return int nombre de lignes de données écrites */
    public function ecrire(SourceExport $source, FormatExport $format, string $chemin): int
    {
        return match ($format) {
            FormatExport::Csv => $this->csv($source, $chemin),
            FormatExport::Xlsx => $this->xlsx($source, $chemin),
            FormatExport::Pdf => $this->pdf($source, $chemin),
        };
    }

    public static function neutraliser(mixed $valeur): mixed
    {
        if (is_string($valeur) && $valeur !== '' && in_array($valeur[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$valeur;
        }

        return $valeur;
    }

    private function csv(SourceExport $source, string $chemin): int
    {
        $writer = new WriterCsv(new OptionsCsv(FIELD_DELIMITER: ';')); // point-virgule : Excel en français
        $writer->openToFile($chemin);
        $n = $this->lignes($writer, $source);
        $writer->close();

        return $n;
    }

    private function xlsx(SourceExport $source, string $chemin): int
    {
        $writer = new WriterXlsx;
        $writer->openToFile($chemin);
        $writer->getCurrentSheet()->setName(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $source->titre()) ?? 'Export', 0, 31));
        $n = $this->lignes($writer, $source);
        $writer->close();

        return $n;
    }

    private function lignes(WriterCsv|WriterXlsx $writer, SourceExport $source): int
    {
        $writer->addRow(Row::fromValues(array_map(self::neutraliser(...), $source->colonnes())));
        $n = 0;
        foreach ($source->lignes() as $ligne) {
            $writer->addRow(Row::fromValues(array_map(self::neutraliser(...), $ligne)));
            $n++;
        }

        return $n;
    }

    private function pdf(SourceExport $source, string $chemin): int
    {
        $lignes = [];
        foreach ($source->lignes() as $ligne) {
            $lignes[] = $ligne;
            if (count($lignes) > self::PDF_LIGNES_MAX) {
                throw ExportRefuse::pdfTropLong();
            }
        }
        $pdf = Pdf::loadView('exports.pdf', ['source' => $source, 'lignes' => $lignes, 'genereLe' => now()])->setPaper('a4', count($source->colonnes()) > 5 ? 'landscape' : 'portrait');
        file_put_contents($chemin, $pdf->output());

        return count($lignes);
    }
}

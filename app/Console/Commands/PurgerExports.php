<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Export;
use App\Services\Fichiers\FichiersPrives;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Supprime les fichiers d'export expirés (24 h) ou jamais téléchargés ; la trace de l'export (journal) est conservée sans le chemin. */
final class PurgerExports extends Command
{
    protected $signature = 'besypo:purger-exports';

    protected $description = 'Supprime les fichiers d\'export expirés';

    public function handle(): int
    {
        $n = 0;
        foreach (Export::query()->whereNotNull('chemin')->where('expire_le', '<', now())->lazyById(100) as $export) {
            Storage::disk(FichiersPrives::DISQUE)->delete((string) $export->chemin);
            Export::query()->whereKey($export->id)->update(['chemin' => null]);
            $n++;
        }
        $this->info($n.' fichier(s) d\'export expiré(s) supprimé(s).');

        return self::SUCCESS;
    }
}

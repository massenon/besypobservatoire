<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Cas;
use App\Notifications\ResumeQuotidienCas;
use App\Services\Notifications\AvisCas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Résumé du matin pour les administrateurs : nombre de cas déclarés ces 24 dernières heures (aucun numéro, aucun nom). */
final class EnvoyerResumeQuotidien extends Command
{
    protected $signature = 'besypo:resume-quotidien';

    protected $description = 'Envoie aux administrateurs le nombre de cas déclarés ces 24 dernières heures';

    public function handle(AvisCas $avis): int
    {
        $nombre = Cas::query()->where('ouvert_le', '>=', now()->subDay())->count();
        if ($nombre === 0) {
            $this->info('Aucun nouveau cas : aucun résumé envoyé.');

            return self::SUCCESS;
        }
        Notification::send($avis->administrateurs(), new ResumeQuotidienCas($nombre));
        $this->info('Résumé envoyé ('.$nombre.' cas).');

        return self::SUCCESS;
    }
}

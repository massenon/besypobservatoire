<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\Cas;
use App\Models\User;
use App\Notifications\RappelCasSansSuivi;
use App\Services\Notifications\AvisCas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Rappel des cas non terminés sans suivi depuis N jours (EX-NTF-04), lancé chaque jour par le planificateur (cron cPanel unique).
 * UN rappel groupé par pair responsable (nombre de cas, jamais de numéro ni de nom) et un pour les administrateurs ; chaque cas n'est
 * rappelé qu'une fois par intervalle (`dernier_rappel_le`). Idempotent : relancé aussitôt, il n'envoie plus rien.
 */
final class RappelerCasSansSuivi extends Command
{
    protected $signature = 'besypo:rappeler-cas-sans-suivi {--jours= : Seuil d\'inactivité en jours (défaut : config besypo.notifications.rappel_cas_jours)} {--simuler : Compte sans rien envoyer}';

    protected $description = 'Prévient les pairs et les administrateurs des cas sans suivi depuis trop longtemps';

    public function handle(AvisCas $avis): int
    {
        $jours = max(1, (int) ($this->option('jours') ?: config('besypo.notifications.rappel_cas_jours', 30)));
        $intervalle = max(1, (int) config('besypo.notifications.rappel_intervalle_jours', 7));
        $limite = now()->subDays($jours)->format('Y-m-d H:i:s');
        $limiteRappel = now()->subDays($intervalle)->format('Y-m-d H:i:s');

        $cas = Cas::query()->whereIn('statut', StatutCas::valeursNonFinales())
            ->whereRaw('coalesce(derniere_activite_le, ouvert_le) < ?', [$limite])
            ->where(fn ($q) => $q->whereNull('dernier_rappel_le')->orWhere('dernier_rappel_le', '<', $limiteRappel))
            ->get(['id', 'pair_responsable_id']);

        if ($cas->isEmpty()) {
            $this->info('Aucun cas à rappeler.');

            return self::SUCCESS;
        }

        $parPair = $cas->groupBy('pair_responsable_id')->map(fn ($groupe): int => $groupe->count());
        $this->info($cas->count().' cas sans suivi depuis plus de '.$jours.' jours, '.$parPair->count().' pair(s) concerné(s).');
        if ($this->option('simuler')) {
            return self::SUCCESS;
        }

        $pairs = User::query()->role('pair')->where('statut', StatutUtilisateur::Actif->value)->whereIn('users.id', $parPair->keys()->all())->get()->keyBy('id');
        foreach ($parPair as $pairId => $nombre) {
            $pair = $pairs->get($pairId);
            if ($pair !== null) {
                $pair->notify(new RappelCasSansSuivi($nombre, $jours));
            }
        }
        Notification::send($avis->administrateurs(), new RappelCasSansSuivi($cas->count(), $jours));

        foreach ($cas->pluck('id')->chunk(500) as $lot) {
            Cas::query()->whereIn('id', $lot->all())->toBase()->update(['dernier_rappel_le' => now()]);
        }

        return self::SUCCESS;
    }
}

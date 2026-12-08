<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy;

use App\Domain\Enums\StatutImport;
use App\Models\ImportRun;
use App\Services\ImportLegacy\Importeurs\CasImporteur;
use App\Services\ImportLegacy\Importeurs\CategorieImporteur;
use App\Services\ImportLegacy\Importeurs\ChatImporteur;
use App\Services\ImportLegacy\Importeurs\CompteVictimeLegacyImporteur;
use App\Services\ImportLegacy\Importeurs\Importeur;
use App\Services\ImportLegacy\Importeurs\JournalLegacyImporteur;
use App\Services\ImportLegacy\Importeurs\ParametreImporteur;
use App\Services\ImportLegacy\Importeurs\SuiviImporteur;
use App\Services\ImportLegacy\Importeurs\TypeViolenceImporteur;
use App\Services\ImportLegacy\Importeurs\UtilisateurImporteur;
use App\Services\ImportLegacy\Importeurs\VictimeImporteur;
use App\Services\ImportLegacy\Source\SourceLegacy;
use Database\Seeders\ReferentielsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Orchestre l'import des 10 tables legacy dans l'ordre des dépendances. Idempotent ; en simulation, tout est écrit puis
 * annulé (mêmes compteurs, rien de conservé). Les garde-fous d'environnement sont vérifiés par la commande AVANT d'arriver ici.
 */
final class ImportateurLegacy
{
    /**
     * @param  array{simulation: bool, anonymise: bool, mise_a_jour: bool, lot: int, photos: ?string, lance_par: ?string}  $options
     */
    public function executer(SourceLegacy $source, array $options): ImportRun
    {
        if (ImportRun::query()->where('statut', StatutImport::EnCours->value)->exists()) {
            throw new RuntimeException('Un import est déjà en cours : une seule exécution à la fois.');
        }

        $simulation = $options['simulation'];
        if ($simulation) {
            DB::beginTransaction();
        }
        $run = null;

        try {
            $run = new ImportRun;
            $run->forceFill([
                'statut' => StatutImport::EnCours,
                'options' => ['simulation' => $simulation, 'mise_a_jour' => $options['mise_a_jour'], 'lot' => $options['lot'], 'photos' => $options['photos'] !== null],
                'source_empreinte' => $source->empreinte(),
                'anonymise' => $options['anonymise'],
                'environnement' => app()->environment(),
                'debut' => now(),
                'lance_par' => $options['lance_par'],
            ])->save();

            // Rôles et référentiels de base : idempotents, nécessaires aux affectations de rôle et aux rattachements.
            app(RolesAndPermissionsSeeder::class)->run();
            app(ReferentielsSeeder::class)->run();

            $ctx = new ContexteImport(
                $run, $source, new Anonymiseur,
                $options['anonymise'], $options['mise_a_jour'], $simulation, max(1, $options['lot']), $options['photos'],
            );

            activity()->disableLogging();
            foreach ($this->etapes() as $etape) {
                $etape->executer($ctx);
            }

            $rapport = (new RapportParite)->construire($ctx);
            $run->forceFill(['statut' => StatutImport::Termine, 'fin' => now(), 'rapport' => $rapport])->save();
        } catch (Throwable $e) {
            if (! $simulation && $run !== null && $run->exists) {
                $run->forceFill(['statut' => StatutImport::Echoue, 'fin' => now(), 'rapport' => ['erreur' => class_basename($e)]])->save();
            }
            throw $e;
        } finally {
            activity()->enableLogging();
            if ($simulation) {
                DB::rollBack();
            }
        }

        return $run;
    }

    /** @return list<Importeur|CompteVictimeLegacyImporteur|ParametreImporteur> */
    private function etapes(): array
    {
        return [
            new TypeViolenceImporteur,
            new CategorieImporteur,
            new UtilisateurImporteur,
            new CompteVictimeLegacyImporteur,
            new VictimeImporteur,
            new CasImporteur,
            new SuiviImporteur,
            new JournalLegacyImporteur,
            new ChatImporteur,
            new ParametreImporteur,
        ];
    }
}

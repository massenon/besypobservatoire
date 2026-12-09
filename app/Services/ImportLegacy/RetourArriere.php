<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy;

use App\Domain\Enums\StatutImport;
use App\Models\ArchiveActiviteLegacy;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\Conversation;
use App\Models\ImportRun;
use App\Models\Message;
use App\Models\SuiviCas;
use App\Models\TexteConsentement;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Retour arrière d'une exécution : supprime physiquement, en une transaction et dans l'ordre inverse des dépendances,
 * les lignes CRÉÉES par ce run (pas celles fusionnées dans un existant), puis les fichiers copiés.
 * Les lignes modifiées par `--update` ne sont pas restaurées : le filet est la sauvegarde exigée avant l'import.
 */
final class RetourArriere
{
    /** Ordre de suppression : dépendants d'abord. */
    private const ORDRE = [
        'messages' => Message::class,
        'archives_activite_legacy' => ArchiveActiviteLegacy::class,
        'suivis_cas' => SuiviCas::class,
        'cas' => Cas::class,
        'conversations' => Conversation::class,
        'victimes' => Victime::class,
        'users' => User::class,
        'types_violence' => TypeViolence::class,
        'categories_cas' => CategorieCas::class,
        'textes_consentement' => TexteConsentement::class,
    ];

    /** @return array<string, int> nombre de lignes supprimées par table */
    public function executer(ImportRun $run): array
    {
        if ($run->statut === StatutImport::Annule) {
            throw new RuntimeException('Cette exécution a déjà été annulée.');
        }
        $supprimes = [];

        DB::transaction(function () use ($run, &$supprimes): void {
            foreach (self::ORDRE as $table => $classe) {
                $supprimes[$table] = $this->supprimer($run, $table, $classe);
            }
            $run->mappings()->delete();
            $run->forceFill(['statut' => StatutImport::Annule, 'fin' => now()])->save();
        });

        return $supprimes;
    }

    /** @param class-string<Model> $classe */
    private function supprimer(ImportRun $run, string $table, string $classe): int
    {
        $ids = $run->mappings()->where('modele_type', $table)->where('modele_cree', true)->whereNotNull('modele_id')->pluck('modele_id')->unique();
        $nombre = 0;
        foreach ($ids as $id) {
            $suppressionLogique = in_array(SoftDeletes::class, class_uses_recursive($classe), true);
            $modele = $classe::query()->withoutGlobalScopes()->whereKey($id)->first();
            if ($modele === null) {
                continue;
            }
            $chemin = $modele->getAttribute('photo_chemin');
            if ($suppressionLogique) {
                $modele->forceDelete();
            } else {
                // Suppression par requête : les modèles en ajout seul (suivis, messages) interdisent delete() par conception.
                $classe::query()->whereKey($id)->delete();
            }
            if (is_string($chemin) && $chemin !== '') {
                Storage::disk('local')->delete($chemin);
            }
            $nombre++;
        }

        return $nombre;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\GraviteAnomalie;
use App\Models\ArchiveActiviteLegacy;
use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;
use Illuminate\Database\Eloquent\Model;

/** `logs` vers `archives_activite_legacy` : texte chiffré, balises supprimées, jamais rendu en HTML. Anonymisé : « Action historique ». */
final class JournalLegacyImporteur extends Importeur
{
    public function table(): string
    {
        return 'logs';
    }

    protected function cle(): string
    {
        return 'id';
    }

    protected function modele(): string
    {
        return ArchiveActiviteLegacy::class;
    }

    protected function colonnesAttendues(): array
    {
        return ['id', 'id_admin', 'activity', 'created_at'];
    }

    protected function attributs(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): ?array
    {
        $texte = Normaliseur::texteLibre($ligne['activity'] ?? null);
        if ($texte === null) {
            $ctx->anomalie($this->table(), $id, 'champ_vide', GraviteAnomalie::Info, 'Entrée de journal vide : ignorée.', ['activity']);

            return null;
        }

        return [
            'auteur_id' => $ctx->modeleId('admin', $ligne['id_admin'] ?? null),
            'texte' => $ctx->anonymise ? $ctx->anonymiseur->texteJournal() : $texte,
            'date_activite' => Normaliseur::date($ligne['created_at'] ?? null),
            'legacy_id' => $id,
        ];
    }
}

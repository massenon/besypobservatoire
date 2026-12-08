<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\GraviteAnomalie;
use App\Models\SuiviCas;
use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** `suivicas` vers `suivis_cas` : historique sans auteur connu (null) ; la date de repli est celle de l'ouverture du cas. */
final class SuiviImporteur extends Importeur
{
    public function table(): string
    {
        return 'suivicas';
    }

    protected function cle(): string
    {
        return 'id_suivicas';
    }

    protected function modele(): string
    {
        return SuiviCas::class;
    }

    protected function colonnesAttendues(): array
    {
        return ['id_suivicas', 'id_cas', 'qualification', 'action', 'suivi', 'created_at'];
    }

    protected function attributs(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): ?array
    {
        $casId = $ctx->modeleId('cas', $ligne['id_cas'] ?? null);
        if ($casId === null) {
            $ctx->anomalie($this->table(), $id, 'cas_introuvable', GraviteAnomalie::Avertissement, 'Suivi sans cas importé : ignoré.', ['id_cas']);

            return null;
        }

        $taille = mb_strlen((string) ($ligne['action'] ?? '')) + mb_strlen((string) ($ligne['suivi'] ?? ''));
        $action = Normaliseur::texteLibre($ligne['action'] ?? null);
        $suivi = Normaliseur::texteLibre($ligne['suivi'] ?? null);
        if ($action === null && $suivi === null) {
            $ctx->anomalie($this->table(), $id, 'suivi_vide', GraviteAnomalie::Avertissement, 'Suivi sans action ni contenu : ignoré.', ['action', 'suivi']);

            return null;
        }
        if ($ctx->anonymise) {
            $action = $action === null ? null : $ctx->anonymiseur->texte('suivicas', $id, max(20, intdiv($taille, 2)));
            $suivi = $suivi === null ? null : $ctx->anonymiseur->texte('suivicas', $id.'s', max(20, intdiv($taille, 2)));
        }

        $qualification = Normaliseur::texteLibre($ligne['qualification'] ?? null);
        if ($qualification !== null && mb_strlen($qualification) > 255) {
            $ctx->anomalie($this->table(), $id, 'tronque', GraviteAnomalie::Avertissement, 'Qualification trop longue : tronquée à 255 caractères.', ['qualification']);
            $qualification = mb_substr($qualification, 0, 255);
        }

        $date = Normaliseur::date($ligne['created_at'] ?? null);
        if ($date === null) {
            $date = Normaliseur::date(DB::table('cas')->where('id', $casId)->value('ouvert_le')) ?? now();
            $ctx->anomalie($this->table(), $id, 'date_inconnue', GraviteAnomalie::Info, 'Date du suivi inconnue : date d\'ouverture du cas utilisée.', ['created_at']);
        }

        return [
            'cas_id' => $casId,
            'auteur_id' => null,
            'date_suivi' => $date,
            'qualification' => $ctx->anonymise ? null : $qualification,
            'action' => $action,
            'suivi' => $suivi,
            'legacy_id' => $id,
            'created_at' => $date,
            'updated_at' => $date,
        ];
    }

    protected function apresEnregistrement(ContexteImport $ctx, array $ligne, Model $modele, bool $cree): void
    {
        if (! $modele instanceof SuiviCas) {
            return;
        }
        DB::table('cas')->where('id', $modele->cas_id)
            ->where(fn ($q) => $q->whereNull('derniere_activite_le')->orWhere('derniere_activite_le', '<', $modele->date_suivi))
            ->update(['derniere_activite_le' => $modele->date_suivi]);
    }
}

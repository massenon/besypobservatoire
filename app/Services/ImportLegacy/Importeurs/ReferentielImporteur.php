<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\GraviteAnomalie;
use App\Models\ImportMapping;
use App\Models\Referentiel;
use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * `violence_type` et `category` : un libellé en double (insensible à la casse) est fusionné dans la première ligne,
 * les deux identifiants legacy pointent vers elle. Un libellé déjà semé est rattaché sans anomalie.
 */
abstract class ReferentielImporteur extends Importeur
{
    /** Préfixe des colonnes legacy : `lib_<suffixe>`, `id_<suffixe>`. */
    abstract protected function suffixe(): string;

    protected function cle(): string
    {
        return 'id_'.$this->suffixe();
    }

    protected function colonnesAttendues(): array
    {
        return ['id_'.$this->suffixe(), 'lib_'.$this->suffixe(), 'description', 'status', 'slug'];
    }

    protected function fusionner(ContexteImport $ctx, array $ligne, int $id): ?Model
    {
        $libelle = Normaliseur::texte($ligne['lib_'.$this->suffixe()] ?? null, 120);
        if ($libelle === null) {
            return null;
        }
        /** @var class-string<Referentiel> $classe */
        $classe = $this->modele();
        $existant = $classe::query()->whereRaw('lower(libelle) = ?', [mb_strtolower($libelle)])->first();
        if ($existant === null) {
            return null;
        }
        $dejaImporte = $existant->legacy_id !== null || ImportMapping::query()->where('table_legacy', $this->table())->where('modele_id', $existant->getKey())->exists();
        if ($dejaImporte) {
            $ctx->anomalie($this->table(), $id, 'libelle_doublon', GraviteAnomalie::Avertissement, 'Libellé en double : fusionné dans la première ligne.', ['lib_'.$this->suffixe()]);
        }

        return $existant;
    }

    protected function attributs(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): ?array
    {
        $libelle = Normaliseur::texte($ligne['lib_'.$this->suffixe()] ?? null, 120);
        if ($libelle === null) {
            $ctx->anomalie($this->table(), $id, 'champ_vide', GraviteAnomalie::Erreur, 'Libellé vide : ligne ignorée.', ['lib_'.$this->suffixe()]);

            return null;
        }
        /** @var class-string<Referentiel> $classe */
        $classe = $this->modele();
        $slug = Normaliseur::texte($ligne['slug'] ?? null, 140) ?? Str::slug($libelle);
        $slug = Str::slug($slug) ?: 'element';
        if ($classe::query()->where('slug', $slug)->when($existant, fn ($q) => $q->whereKeyNot($existant?->getKey()))->exists()) {
            $slug = Str::limit($slug, 120, '').'-'.$id;
        }

        return [
            'libelle' => $libelle,
            'slug' => $slug,
            'description' => Normaliseur::texteLibre($ligne['description'] ?? null) !== null ? Str::limit((string) Normaliseur::texteLibre($ligne['description']), 480, '') : null,
            'actif' => (string) ($ligne['status'] ?? '1') === '1',
            'legacy_id' => $id,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Source;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lit un schéma legacy déjà chargé et déclaré comme connexion Laravel (option `--connexion`). Lecture seule. */
final class SourceConnexion implements SourceLegacy
{
    public function __construct(private readonly string $connexion) {}

    public function colonnes(string $table): ?array
    {
        $schema = Schema::connection($this->connexion);

        return $schema->hasTable($table) ? $schema->getColumnListing($table) : null;
    }

    public function lignes(string $table): iterable
    {
        foreach (DB::connection($this->connexion)->table($table)->cursor() as $ligne) {
            yield (array) $ligne;
        }
    }

    public function empreinte(): string
    {
        return hash('sha256', 'connexion:'.$this->connexion.':'.(string) config('database.connections.'.$this->connexion.'.database'));
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\StatutImport;
use App\Models\Concerns\AUnUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Exécution de l'import des données historiques. Le rapport ne contient aucune donnée personnelle.
 *
 * @property int $id
 * @property string $ulid
 * @property StatutImport $statut
 * @property ?array<string, mixed> $options
 * @property ?string $source_empreinte
 * @property bool $anonymise
 * @property string $environnement
 * @property ?Carbon $debut
 * @property ?Carbon $fin
 * @property ?array<string, mixed> $rapport
 * @property ?string $lance_par
 */
class ImportRun extends Model
{
    use AUnUlid;

    protected $table = 'import_runs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'statut' => StatutImport::class,
            'options' => 'array',
            'rapport' => 'array',
            'anonymise' => 'boolean',
            'debut' => 'datetime',
            'fin' => 'datetime',
        ];
    }

    /** @return HasMany<ImportMapping, $this> */
    public function mappings(): HasMany
    {
        return $this->hasMany(ImportMapping::class, 'run_id');
    }

    /** @return HasMany<ImportAnomalie, $this> */
    public function anomalies(): HasMany
    {
        return $this->hasMany(ImportAnomalie::class, 'run_id');
    }
}

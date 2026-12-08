<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\GraviteAnomalie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anomalie relevée à l'import. Le message ne contient jamais de donnée personnelle ; `donnees` ne liste que des noms de colonnes.
 *
 * @property int $id
 * @property int $run_id
 * @property string $table_legacy
 * @property ?int $id_legacy
 * @property string $code
 * @property GraviteAnomalie $gravite
 * @property string $message
 * @property ?array<string, mixed> $donnees
 * @property bool $resolue
 */
class ImportAnomalie extends Model
{
    protected $table = 'import_anomalies';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['gravite' => GraviteAnomalie::class, 'donnees' => 'array', 'resolue' => 'boolean'];
    }

    /** @return BelongsTo<ImportRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ImportRun::class, 'run_id');
    }
}

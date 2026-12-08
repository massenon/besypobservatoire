<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Correspondance ligne legacy vers modèle cible : clé d'idempotence et support du retour arrière.
 *
 * @property int $id
 * @property int $run_id
 * @property string $table_legacy
 * @property int $id_legacy
 * @property string $modele_type
 * @property ?int $modele_id
 * @property bool $modele_cree
 * @property string $empreinte
 */
class ImportMapping extends Model
{
    protected $table = 'import_mappings';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['modele_cree' => 'boolean'];
    }

    /** @return BelongsTo<ImportRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ImportRun::class, 'run_id');
    }
}

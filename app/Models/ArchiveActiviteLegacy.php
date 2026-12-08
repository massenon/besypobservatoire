<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ancien journal d'activité (`logs`) conservé en lecture seule. Texte libre chiffré, jamais rendu en HTML.
 *
 * @property int $id
 * @property ?int $auteur_id
 * @property string $texte
 * @property ?Carbon $date_activite
 * @property ?int $legacy_id
 */
class ArchiveActiviteLegacy extends Model
{
    protected $table = 'archives_activite_legacy';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['texte' => 'encrypted', 'date_activite' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}

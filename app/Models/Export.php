<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\FormatExport;
use App\Models\Concerns\AUnUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trace d'un export de rapport ou de liste (qui, quoi, quand, combien de lignes). Le fichier expire sous 24 h.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $rapport
 * @property FormatExport $format
 * @property ?array<string, mixed> $filtres
 * @property int $lignes
 * @property ?string $chemin
 * @property ?Carbon $expire_le
 */
class Export extends Model
{
    use AUnUlid;

    public const UPDATED_AT = null;

    protected $table = 'exports';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['format' => FormatExport::class, 'filtres' => 'array', 'expire_le' => 'datetime', 'telecharge_le' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

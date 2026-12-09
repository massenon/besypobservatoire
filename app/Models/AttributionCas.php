<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AUnUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Historique d'attribution d'un cas à un pair par un administrateur (D-45) : ajout seul.
 *
 * @property int $id
 * @property string $ulid
 * @property int $cas_id
 * @property ?int $de_pair_id
 * @property ?int $vers_pair_id
 * @property ?int $attribue_par_id
 * @property string $motif
 * @property ?Carbon $created_at
 * @property-read ?User $dePair
 * @property-read ?User $versPair
 * @property-read ?User $attribuePar
 */
class AttributionCas extends Model
{
    use AUnUlid;

    protected $table = 'attributions_cas';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('L\'historique d\'attribution est en ajout seul.'));
        static::deleting(fn () => throw new LogicException('L\'historique d\'attribution ne peut pas être supprimé.'));
    }

    protected function casts(): array
    {
        return ['motif' => 'encrypted'];
    }

    /** @return BelongsTo<Cas, $this> */
    public function cas(): BelongsTo
    {
        return $this->belongsTo(Cas::class, 'cas_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function dePair(): BelongsTo
    {
        return $this->belongsTo(User::class, 'de_pair_id');
    }

    /** @return BelongsTo<User, $this> */
    public function versPair(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vers_pair_id');
    }

    /** @return BelongsTo<User, $this> */
    public function attribuePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attribue_par_id');
    }
}

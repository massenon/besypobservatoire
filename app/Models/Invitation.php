<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Invitation d'un membre du personnel (usage unique, 72 h). Seul le SHA-256 du jeton est stocké.
 *
 * @property int $id
 * @property int $user_id
 * @property string $jeton_hash
 * @property Carbon $expire_le
 * @property ?Carbon $utilise_le
 * @property-read User $user
 */
class Invitation extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['expire_le' => 'datetime', 'utilise_le' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function estValide(): bool
    {
        return $this->utilise_le === null && $this->expire_le->isFuture();
    }
}

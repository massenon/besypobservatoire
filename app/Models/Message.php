<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Message de chat (contenu chiffré). Non modifiable et non supprimable (RG-031) : seul le masquage est possible.
 *
 * @property int $id
 * @property int $conversation_id
 * @property ?int $user_id
 * @property bool $de_victime
 * @property string $contenu
 * @property ?Carbon $lu_le
 * @property bool $masque
 * @property ?int $masque_par_id
 * @property ?Carbon $masque_le
 * @property ?string $masque_motif
 * @property ?int $legacy_id
 * @property ?Carbon $created_at
 * @property-read Conversation $conversation
 * @property-read ?User $auteur
 */
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'messages';

    protected static function booted(): void
    {
        // RG-031 : ni modification ni suppression ; seuls l'accusé de lecture et le masquage évoluent.
        static::updating(function (Message $message): void {
            if (array_diff(array_keys($message->getDirty()), ['lu_le', 'masque', 'masque_par_id', 'masque_le', 'masque_motif']) !== []) {
                throw new LogicException('Un message est non modifiable.');
            }
        });
        static::deleting(fn () => throw new LogicException('Un message ne peut pas être supprimé.'));
    }

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['contenu' => 'encrypted', 'de_victime' => 'boolean', 'masque' => 'boolean', 'masque_le' => 'datetime', 'masque_motif' => 'encrypted', 'lu_le' => 'datetime'];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function masquePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'masque_par_id');
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

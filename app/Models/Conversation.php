<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\TypeConversation;
use App\Models\Concerns\AUnUlid;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Conversation INTERNE au personnel (D-06). Le type `archive_victime` ne contient que l'historique importé :
 * lecture seule, réservée aux administrateurs, jamais réutilisée comme canal actif.
 *
 * @property int $id
 * @property string $ulid
 * @property TypeConversation $type
 * @property ?int $cas_id
 * @property ?int $victime_id
 * @property ?string $sujet
 * @property ?Carbon $dernier_message_le
 */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use AUnUlid, HasFactory;

    protected $table = 'conversations';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['type' => TypeConversation::class, 'dernier_message_le' => 'datetime'];
    }

    /** @return BelongsToMany<User, $this> */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants', 'conversation_id', 'user_id')->withPivot('dernier_lu_le');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return BelongsTo<Cas, $this> */
    public function cas(): BelongsTo
    {
        return $this->belongsTo(Cas::class);
    }

    /** @return BelongsTo<Victime, $this> */
    public function victime(): BelongsTo
    {
        return $this->belongsTo(Victime::class)->withTrashed();
    }

    public function estArchive(): bool
    {
        return $this->type === TypeConversation::ArchiveVictime;
    }

    /** @param Builder<Conversation> $requete */
    public function scopeArchives(Builder $requete): void
    {
        $requete->where('type', TypeConversation::ArchiveVictime->value);
    }

    /**
     * Conversations actives auxquelles l'utilisateur participe (les archives n'en font jamais partie).
     *
     * @param  Builder<Conversation>  $requete
     */
    public function scopeDe(Builder $requete, User $user): void
    {
        $requete->where('type', '!=', TypeConversation::ArchiveVictime->value)
            ->whereHas('participants', fn (Builder $q) => $q->where('users.id', $user->id));
    }
}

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
use Illuminate\Support\Facades\DB;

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

    /**
     * Date de dernière lecture de chaque participant : id d'utilisateur => date (null : jamais lu).
     *
     * @return array<int, ?Carbon>
     */
    public function lectures(): array
    {
        $resultat = [];
        foreach (DB::table('conversation_participants')->where('conversation_id', $this->id)->get(['user_id', 'dernier_lu_le']) as $ligne) {
            $resultat[(int) $ligne->user_id] = $ligne->dernier_lu_le === null ? null : Carbon::parse((string) $ligne->dernier_lu_le);
        }

        return $resultat;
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

    /**
     * Conversations que l'utilisateur a le DROIT de lire (jamais d'exception, super administrateur compris) : interne = participant ;
     * cas = cas visible de l'utilisateur (pair responsable ou administrateur, mineur : habilitation). Les archives n'en font pas partie.
     *
     * @param  Builder<Conversation>  $requete
     */
    public function scopeLisiblesPar(Builder $requete, User $user): void
    {
        $requete->where(function (Builder $q) use ($user): void {
            $q->where(fn (Builder $i) => $i->where('type', TypeConversation::Interne->value)
                ->whereHas('participants', fn (Builder $p) => $p->where('users.id', $user->id)))
                ->orWhere(fn (Builder $c) => $c->where('type', TypeConversation::Cas->value)
                    ->whereHas('cas', fn (Builder $k) => $k->visiblePar($user)));
        });
    }
}

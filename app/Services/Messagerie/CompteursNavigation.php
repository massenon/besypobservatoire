<?php

declare(strict_types=1);

namespace App\Services\Messagerie;

use App\Domain\Enums\TypeConversation;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compteurs de la barre latérale et de la cloche : UNE requête agrégée chacun, mémoïsée pour la requête HTTP
 * (la cloche, la barre latérale et le bandeau d'une page n'interrogent donc la base qu'une fois). EX-CHT-04 : 2 requêtes au plus.
 * Le calcul des messages non lus applique le même périmètre que `Conversation::lisiblesPar` (jamais d'exception).
 */
final class CompteursNavigation
{
    /** @var array<int, int> */
    private array $messages = [];

    /** @var array<int, int> */
    private array $notifications = [];

    public function messagesNonLus(User $user): int
    {
        return $this->messages[$user->id] ??= $this->calculerMessages($user);
    }

    public function notificationsNonLues(User $user): int
    {
        return $this->notifications[$user->id] ??= (int) DB::table('notifications')
            ->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)->whereNull('read_at')->count();
    }

    /**
     * Messages non lus par conversation pour UNE page de liste (une requête) : id de conversation => nombre.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, int>
     */
    public function nonLusParConversation(User $user, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return DB::table('messages as m')
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'm.conversation_id')->where('cp.user_id', $user->id))
            ->whereIn('m.conversation_id', $ids)->where('m.masque', false)
            ->where(fn ($q) => $q->where('m.user_id', '!=', $user->id)->orWhereNull('m.user_id'))
            ->where(fn ($q) => $q->whereNull('cp.dernier_lu_le')->orWhereColumn('m.created_at', '>', 'cp.dernier_lu_le'))
            ->groupBy('m.conversation_id')->selectRaw('m.conversation_id as id, count(*) as n')->pluck('n', 'id')
            ->map(fn ($n): int => (int) $n);
    }

    public function oublier(): void
    {
        $this->messages = [];
        $this->notifications = [];
    }

    private function calculerMessages(User $user): int
    {
        $admin = $user->estAdmin();
        $mineurs = Victime::peutConsulterMineurs($user);

        return (int) DB::table('messages as m')
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'm.conversation_id')->where('cp.user_id', $user->id))
            ->join('conversations as c', 'c.id', '=', 'm.conversation_id')
            ->leftJoin('cas', 'cas.id', '=', 'c.cas_id')
            ->where('c.type', '!=', TypeConversation::ArchiveVictime->value)
            ->where(fn ($q) => $q->where('m.user_id', '!=', $user->id)->orWhereNull('m.user_id'))
            ->where('m.masque', false)
            ->where(fn ($q) => $q->whereNull('cp.dernier_lu_le')->orWhereColumn('m.created_at', '>', 'cp.dernier_lu_le'))
            ->where(function ($q) use ($admin, $mineurs, $user): void {
                $q->where('c.type', TypeConversation::Interne->value)
                    ->orWhere(function ($k) use ($admin, $mineurs, $user): void {
                        $k->where('c.type', TypeConversation::Cas->value)->whereNull('cas.deleted_at')
                            ->when(! $admin, fn ($w) => $w->where('cas.pair_responsable_id', $user->id))
                            ->when(! $mineurs, fn ($w) => $w->whereNotExists(fn ($e) => $e->selectRaw('1')->from('victimes as v')
                                ->whereColumn('v.id', 'cas.victime_id')->whereIn('v.tranche_age', Victime::tranchesMineures())));
                    });
            })
            ->count();
    }
}

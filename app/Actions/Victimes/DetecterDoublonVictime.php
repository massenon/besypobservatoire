<?php

declare(strict_types=1);

namespace App\Actions\Victimes;

use App\Models\User;
use App\Models\Victime;
use Illuminate\Database\Eloquent\Collection;

/**
 * Doublon potentiel par empreinte de téléphone ou d'e-mail (EX-VIC-06). Non bloquant. Le résultat ne révèle jamais
 * une fiche hors du périmètre de l'utilisateur : il en indique seulement le nombre (message neutre).
 */
final class DetecterDoublonVictime
{
    /** @return array{visibles: Collection<int, Victime>, masques: int} */
    public function handle(?string $telephone, ?string $email, User $utilisateur, ?Victime $sauf = null): array
    {
        $vide = ['visibles' => new Collection, 'masques' => 0];
        if (($telephone === null || $telephone === '') && ($email === null || $email === '')) {
            return $vide;
        }

        $toutes = Victime::query()->where(function ($q) use ($telephone, $email): void {
            if ($telephone !== null && $telephone !== '') {
                $q->orWhere(fn ($t) => $t->avecTelephone($telephone));
            }
            if ($email !== null && $email !== '') {
                $q->orWhere(fn ($m) => $m->avecEmail($email));
            }
        })->when($sauf !== null, fn ($q) => $q->whereKeyNot($sauf?->getKey()));

        $ids = (clone $toutes)->pluck('id');
        if ($ids->isEmpty()) {
            return $vide;
        }
        $visibles = Victime::query()->whereIn('id', $ids)->visiblePar($utilisateur)->get(['id', 'ulid', 'code']);

        return ['visibles' => $visibles, 'masques' => $ids->count() - $visibles->count()];
    }
}

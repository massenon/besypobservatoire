<?php

declare(strict_types=1);

namespace App\Actions\Parametres;

use App\Domain\Enums\TypeTexteConsentement;
use App\Models\TexteConsentement;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Publie une NOUVELLE version d'un texte de consentement (EX-CNF-01, RG-015) : le texte publié est immuable, l'ancienne version
 * est désactivée mais conservée (les consentements déjà recueillis y restent rattachés et ne changent pas).
 */
final class PublierTexteConsentement
{
    public function handle(TypeTexteConsentement $type, string $version, string $contenu, User $acteur): TexteConsentement
    {
        return DB::transaction(function () use ($type, $version, $contenu, $acteur): TexteConsentement {
            TexteConsentement::query()->where('type', $type->value)->where('actif', true)->update(['actif' => false]);
            $texte = new TexteConsentement;
            $texte->forceFill(['version' => $version, 'type' => $type, 'contenu' => $contenu, 'publie_le' => now(), 'actif' => true])->save();
            Journal::gestion('parametres', 'consentement.texte_publie', $acteur, $texte, ['type' => $type->value, 'version' => $version]);

            return $texte;
        });
    }
}

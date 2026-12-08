<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Models\User;
use App\Services\Journal\Journal;

/** Modification des informations d'un pair. L'e-mail change seulement ici (jamais par l'intéressé) ; le journal ne garde que les noms de champs. */
final class ModifierPair
{
    /** @param  array{prenom: string, nom: string, email: string, telephone: ?string, genre: string, ville: string, pays: string, adresse: ?string}  $donnees */
    public function handle(User $pair, array $donnees, User $acteur): void
    {
        $pair->fill(['prenom' => trim($donnees['prenom']), 'nom' => trim($donnees['nom']), 'telephone' => $donnees['telephone'] ?: null, 'ville' => trim($donnees['ville']), 'pays' => trim($donnees['pays'])]);
        $pair->forceFill([
            'email' => mb_strtolower(trim($donnees['email'])),
            'genre' => $donnees['genre'],
            'adresse' => ($donnees['adresse'] ?? '') !== '' ? $donnees['adresse'] : null,
        ]);
        $champs = array_keys($pair->getDirty());
        if ($champs === []) {
            return;
        }
        if ($pair->isDirty('email')) {
            $pair->email_verified_at = $pair->password === null ? null : $pair->email_verified_at;
        }
        $pair->save();

        Journal::gestion('pairs', 'pair.modifie', $acteur, $pair, ['champs' => array_values(array_diff($champs, ['updated_at']))]);
    }
}

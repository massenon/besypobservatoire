<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;

/** Création d'un pair par un administrateur : compte `en_attente` sans mot de passe + e-mail d'invitation (SCR-PAI-02). */
final class CreerPair
{
    public function __construct(private readonly InviterPair $inviter) {}

    /** @param  array{prenom: string, nom: string, email: string, telephone: ?string, genre: string, ville: string, pays: string, adresse: ?string}  $donnees */
    public function handle(array $donnees, User $acteur): User
    {
        $pair = DB::transaction(function () use ($donnees): User {
            $user = new User(['prenom' => trim($donnees['prenom']), 'nom' => trim($donnees['nom']), 'telephone' => $donnees['telephone'] ?: null, 'ville' => trim($donnees['ville']), 'pays' => trim($donnees['pays'])]);
            $user->forceFill([
                'email' => mb_strtolower(trim($donnees['email'])),
                'genre' => $donnees['genre'],
                'adresse' => ($donnees['adresse'] ?? '') !== '' ? $donnees['adresse'] : null,
                'statut' => StatutUtilisateur::EnAttente,
                'password' => null,
            ])->save();
            $user->assignRole(RoleUtilisateur::Pair->value);

            return $user;
        });

        Journal::gestion('pairs', 'pair.cree', $acteur, $pair);
        $this->inviter->handle($pair, $acteur);

        return $pair;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Domain\Enums\DecisionDemande;
use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\DemandeAcces;
use App\Models\User;
use App\Notifications\InscriptionNonAboutie;
use App\Notifications\VerifierAdresseEmail;
use App\Services\Journal\Journal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * Dépôt d'une demande d'inscription de pair (fin de l'étape 3). Crée un compte `en_attente` sans accès.
 *
 * Pas d'énumération : que l'adresse ou le téléphone existent déjà ou non, l'appelant ne voit aucune différence ;
 * le titulaire de l'adresse est prévenu par e-mail. Un hachage est toujours calculé pour égaliser le temps.
 */
final class DeposerDemandeInscription
{
    /**
     * @param  array{prenom: string, nom: string, genre: string, ville: string, pays: string, email: string, telephone: ?string, password: string}  $donnees
     * @return bool true si un compte a été créé (usage interne et tests ; l'interface ne doit pas s'en servir)
     */
    public function handle(array $donnees, string $ip): bool
    {
        $email = mb_strtolower(trim($donnees['email']));
        $telephone = ($donnees['telephone'] ?? '') !== '' ? $donnees['telephone'] : null;
        $motDePasse = Hash::make($donnees['password']);

        if ($this->enConflit($email, $telephone)) {
            return $this->signalerConflit($email);
        }

        try {
            $user = DB::transaction(function () use ($donnees, $email, $telephone, $motDePasse, $ip): User {
                $user = new User(['prenom' => trim($donnees['prenom']), 'nom' => trim($donnees['nom']), 'ville' => trim($donnees['ville']), 'pays' => trim($donnees['pays'])]);
                $user->forceFill([
                    'email' => $email,
                    'telephone' => $telephone,
                    'password' => $motDePasse,
                    'genre' => $donnees['genre'],
                    'statut' => StatutUtilisateur::EnAttente,
                    'engagement_version' => (string) config('besypo.engagement.version'),
                    'engagement_accepte_le' => now(),
                ])->save();
                $user->assignRole(RoleUtilisateur::Pair->value);

                $demande = new DemandeAcces;
                $demande->forceFill([
                    'user_id' => $user->id,
                    'decision' => DecisionDemande::EnAttente,
                    'ip_hash' => hash_hmac('sha256', $ip, (string) config('app.key')),
                ])->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Course entre deux demandes simultanées : même traitement qu'un doublon.
            return $this->signalerConflit($email);
        }

        $user->notify(new VerifierAdresseEmail);
        Journal::securite('inscription.deposee', $user);

        return true;
    }

    private function enConflit(string $email, ?string $telephone): bool
    {
        return User::withTrashed()
            ->where(fn ($q) => $q->where('email', $email)->when($telephone !== null, fn ($q) => $q->orWhere('telephone', $telephone)))
            ->exists();
    }

    private function signalerConflit(string $email): bool
    {
        Notification::route('mail', $email)->notify(new InscriptionNonAboutie);
        Journal::securite('inscription.doublon', null, ['email_hash' => Journal::empreinteEmail($email)]);

        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\GraviteAnomalie;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\User;
use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * `admin` vers `users`. Les hachages de mot de passe et les jetons ne sont JAMAIS repris (ils dérivent d'identifiants exposés) :
 * chaque compte recevra une invitation. Aucun compte n'est promu administrateur ; les comptes sans rôle `pair` sont archivés.
 */
final class UtilisateurImporteur extends Importeur
{
    /** @var array<string, int> adresse réelle => identifiant legacy de sa première occurrence */
    private array $premiersEmails = [];

    /** @var array<string, int> numéro réel => identifiant legacy de sa première occurrence */
    private array $premiersTelephones = [];

    public function table(): string
    {
        return 'admin';
    }

    protected function cle(): string
    {
        return 'id_admin';
    }

    protected function modele(): string
    {
        return User::class;
    }

    protected function colonnesAttendues(): array
    {
        return ['id_admin', 'email', 'username', 'firstname', 'lastname', 'phonenumber', 'type_admin', 'gender', 'city', 'country', 'address', 'photo'];
    }

    /**
     * La détection des doublons se fait sur les valeurs RÉELLES de la source (première occurrence par identifiant), pas sur la base :
     * le résultat est donc identique en mode anonymisé et ne dépend pas de l'état de la base cible.
     */
    protected function preparer(ContexteImport $ctx): void
    {
        $this->premiersEmails = $this->premiersTelephones = [];
        $lignes = iterator_to_array($ctx->source->lignes('admin'), false);
        usort($lignes, fn (array $a, array $b): int => (int) ($a['id_admin'] ?? 0) <=> (int) ($b['id_admin'] ?? 0));
        foreach ($lignes as $ligne) {
            $id = (int) ($ligne['id_admin'] ?? 0);
            $email = Normaliseur::email($ligne['email'] ?? null);
            if ($email !== null) {
                $this->premiersEmails[$email] ??= $id;
            }
            $telephone = Normaliseur::telephone($ligne['phonenumber'] ?? null);
            if ($telephone !== null) {
                $this->premiersTelephones[$telephone] ??= $id;
            }
        }
    }

    protected function attributs(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): ?array
    {
        foreach (['password', 'token'] as $secret) {
            if (Normaliseur::texte($ligne[$secret] ?? null) !== null) {
                $ctx->nonRepris('admin.'.$secret);
            }
        }
        foreach (['state', 'birth_date'] as $minimise) {
            if (Normaliseur::texte($ligne[$minimise] ?? null) !== null) {
                $ctx->nonRepris('admin.'.$minimise);
            }
        }

        $reel = $this->email($ctx, $ligne, $id);
        $email = $ctx->anonymise ? $ctx->anonymiseur->email('admin', $id) : $reel;
        $doublonSource = ($this->premiersEmails[$reel] ?? $id) !== $id;
        $doublonBase = ! $ctx->anonymise && User::withTrashed()->where('email', $email)->when($existant, fn ($q) => $q->whereKeyNot($existant?->getKey()))->exists();
        if ($doublonSource || $doublonBase) {
            $ctx->anomalie($this->table(), $id, 'email_doublon', GraviteAnomalie::Erreur, 'Adresse e-mail déjà utilisée : second compte non importé.', ['email']);

            return null;
        }

        [$prenom, $nom] = $this->identite($ctx, $ligne, $id);
        $telephone = $this->telephone($ctx, $ligne, $id, $existant);
        $role = Str::lower((string) Normaliseur::texte($ligne['type_admin'] ?? null));

        if ($role !== 'pair') {
            $ctx->anomalie($this->table(), $id, $role === 'guest' ? 'role_guest' : 'compte_suspect', GraviteAnomalie::Avertissement,
                $role === 'guest' ? 'Compte « guest » : archivé (rôle supprimé).' : 'Compte sans rôle valide (inscription publique de l\'ancien site) : archivé, aucun rôle.', ['type_admin']);
        }

        return [
            'prenom' => $prenom,
            'nom' => $nom,
            'email' => $email,
            'telephone' => $telephone,
            'statut' => $role === 'pair' ? StatutUtilisateur::EnAttente : StatutUtilisateur::Archive,
            'genre' => Normaliseur::genre($ligne['gender'] ?? null),
            'ville' => Normaliseur::texte($ligne['city'] ?? null, 100),
            'pays' => Normaliseur::texte($ligne['country'] ?? null, 100) ?? 'Bénin',
            'adresse' => $ctx->anonymise ? $ctx->anonymiseur->adresse('admin', $id) : Normaliseur::texte($ligne['address'] ?? null),
            'photo_chemin' => $ctx->copierPhoto($ligne['photo'] ?? null, 'admin', $id),
            'legacy_id' => $id,
        ];
    }

    protected function apresEnregistrement(ContexteImport $ctx, array $ligne, Model $modele, bool $cree): void
    {
        if ($cree && Str::lower((string) Normaliseur::texte($ligne['type_admin'] ?? null)) === 'pair' && $modele instanceof User) {
            $modele->assignRole('pair');
        }
    }

    /** @param array<string, mixed> $ligne */
    private function email(ContexteImport $ctx, array $ligne, int $id): string
    {
        $email = Normaliseur::email($ligne['email'] ?? null);
        if ($email !== null) {
            return $email;
        }
        $ctx->anomalie($this->table(), $id, 'email_absent', GraviteAnomalie::Avertissement, 'Adresse e-mail vide ou invalide : adresse technique générée.', ['email']);
        $identifiant = Str::slug((string) Normaliseur::texte($ligne['username'] ?? null)) ?: 'admin-'.$id;

        return $identifiant.'@import.invalid';
    }

    /**
     * @param  array<string, mixed>  $ligne
     * @return array{0: string, 1: string}
     */
    private function identite(ContexteImport $ctx, array $ligne, int $id): array
    {
        if ($ctx->anonymise) {
            return [$ctx->anonymiseur->prenom('admin', $id), $ctx->anonymiseur->nom('admin', $id)];
        }
        $prenom = Normaliseur::nomPropre(Normaliseur::texte($ligne['firstname'] ?? null, 100));
        $nom = Normaliseur::nomPropre(Normaliseur::texte($ligne['lastname'] ?? null, 100));
        if ($prenom === null || $nom === null) {
            $ctx->anomalie($this->table(), $id, 'champ_vide', GraviteAnomalie::Avertissement, 'Prénom ou nom vide : « À compléter ».', ['firstname', 'lastname']);
        }

        return [$prenom ?? 'À compléter', $nom ?? 'À compléter'];
    }

    /** @param array<string, mixed> $ligne */
    private function telephone(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): ?string
    {
        $brut = Normaliseur::texte($ligne['phonenumber'] ?? null);
        $telephone = Normaliseur::telephone($brut);
        if ($brut !== null && $telephone === null) {
            $ctx->anomalie($this->table(), $id, 'telephone_invalide', GraviteAnomalie::Avertissement, 'Numéro de téléphone invalide : non repris.', ['phonenumber']);

            return null;
        }
        if ($telephone === null) {
            return null;
        }
        $doublonSource = ($this->premiersTelephones[$telephone] ?? $id) !== $id;
        $doublonBase = ! $ctx->anonymise && User::withTrashed()->where('telephone', $telephone)->when($existant, fn ($q) => $q->whereKeyNot($existant?->getKey()))->exists();
        if ($doublonSource || $doublonBase) {
            $ctx->anomalie($this->table(), $id, 'telephone_doublon', GraviteAnomalie::Avertissement, 'Numéro déjà utilisé par un autre compte : non repris.', ['phonenumber']);

            return null;
        }

        return $ctx->anonymise ? $ctx->anonymiseur->telephone('admin', $id) : $telephone;
    }
}

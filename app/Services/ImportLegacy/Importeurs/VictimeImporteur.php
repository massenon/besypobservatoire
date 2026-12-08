<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\GraviteAnomalie;
use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\SourceConsentement;
use App\Models\Consentement;
use App\Models\Victime;
use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * `profile` (et `users` pour l'e-mail de repli) vers `victimes`. Chaque victime reçoit un consentement `import_legacy`
 * NON DÉMONTRÉ à régulariser ; les mineurs sont marqués « à vérifier » pour revue manuelle (PROPOSITION_MINEURS §6).
 */
final class VictimeImporteur extends Importeur
{
    /** @var array<int, string> id_user => e-mail de repli (jamais journalisé) */
    private array $emailsComptes = [];

    public function table(): string
    {
        return 'profile';
    }

    protected function cle(): string
    {
        return 'id_profil';
    }

    protected function modele(): string
    {
        return Victime::class;
    }

    protected function colonnesAttendues(): array
    {
        return ['id_profil', 'firstname', 'lastname', 'email', 'phone_number', 'gender', 'marital_status', 'occupation', 'dob', 'country', 'city', 'state', 'address', 'photo', 'id_user', 'id_pair', 'created_at', 'updated_at'];
    }

    protected function champsFiges(): array
    {
        return ['pair_referent_id', 'a_verifier', 'consentement_actif', 'created_at'];
    }

    protected function preparer(ContexteImport $ctx): void
    {
        $this->emailsComptes = [];
        foreach ($ctx->source->lignes('users') as $compte) {
            $email = Normaliseur::email($compte['email'] ?? null);
            if ($email !== null && isset($compte['id_user'])) {
                $this->emailsComptes[(int) $compte['id_user']] = $email;
            }
        }
    }

    protected function lignes(ContexteImport $ctx): iterable
    {
        $lignes = iterator_to_array($ctx->source->lignes('profile'), false);
        usort($lignes, fn (array $a, array $b): int => (int) ($a['id_profil'] ?? 0) <=> (int) ($b['id_profil'] ?? 0));

        return $lignes;
    }

    protected function attributs(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): array
    {
        $aVerifier = false;

        $pairId = $ctx->modeleId('admin', $ligne['id_pair'] ?? null);
        if ($pairId === null) {
            $pairId = $ctx->utilisateurNonAffecte();
            $aVerifier = true;
            $ctx->anomalie($this->table(), $id, 'pair_orphelin', GraviteAnomalie::Avertissement, 'Pair introuvable : victime rattachée au compte « Non affecté ».', ['id_pair']);
        }

        $anon = $ctx->anonymise;
        $prenom = $anon ? $ctx->anonymiseur->prenom('profile', $id) : Normaliseur::texte($ligne['firstname'] ?? null, 100);
        $nom = $anon ? $ctx->anonymiseur->nom('profile', $id) : Normaliseur::texte($ligne['lastname'] ?? null, 100);
        if ($prenom === null || $nom === null) {
            $ctx->anomalie($this->table(), $id, 'champ_vide', GraviteAnomalie::Avertissement, 'Prénom ou nom vide : « Non renseigné ».', ['firstname', 'lastname']);
        }

        [$situation, $inconnue] = Normaliseur::situation($ligne['marital_status'] ?? null);
        if ($inconnue) {
            $ctx->anomalie($this->table(), $id, 'valeur_inconnue', GraviteAnomalie::Avertissement, 'Situation matrimoniale inconnue : « non précisée ».', ['marital_status']);
        }

        $naissance = $this->naissance($ctx, $ligne, $id);
        $cree = Normaliseur::date($ligne['created_at'] ?? null) ?? now();
        $modifie = Normaliseur::date($ligne['updated_at'] ?? null) ?? $cree;

        return [
            'pair_referent_id' => $pairId,
            'prenom' => $prenom ?? 'Non renseigné',
            'nom' => $nom ?? 'Non renseigné',
            'genre' => Normaliseur::genre($ligne['gender'] ?? null),
            'date_naissance' => $naissance?->format('Y-m-d'),
            'situation_matrimoniale' => $situation,
            'profession' => Normaliseur::texte($ligne['occupation'] ?? null, 120),
            'telephone' => $anon ? $ctx->anonymiseur->telephone('profile', $id) : $this->telephone($ctx, $ligne, $id),
            'email' => $anon ? $ctx->anonymiseur->email('profile', $id) : $this->email($ctx, $ligne, $id),
            'pays' => Normaliseur::texte($ligne['country'] ?? null, 100),
            'ville' => Normaliseur::texte($ligne['city'] ?? null, 100),
            'region' => Normaliseur::texte($ligne['state'] ?? null, 100),
            'adresse' => $anon ? $ctx->anonymiseur->adresse('profile', $id) : Normaliseur::texte($ligne['address'] ?? null),
            'photo_chemin' => $ctx->copierPhoto($ligne['photo'] ?? null, 'profile', $id),
            'consentement_actif' => false,
            'a_verifier' => $aVerifier,
            'legacy_id' => $id,
            'created_at' => $cree,
            'updated_at' => $modifie,
        ];
    }

    protected function apresEnregistrement(ContexteImport $ctx, array $ligne, Model $modele, bool $cree): void
    {
        if (! $modele instanceof Victime) {
            return;
        }
        if ($modele->estMineur() && ! $modele->a_verifier) {
            $modele->forceFill(['a_verifier' => true])->save();
            $ctx->anomalie($this->table(), $modele->legacy_id, 'mineur_a_revoir', GraviteAnomalie::Avertissement, 'Dossier de mineur : revue manuelle requise.', ['dob']);
        }
        if (! $cree) {
            return;
        }
        $consentement = new Consentement;
        $consentement->forceFill([
            'victime_id' => $modele->id,
            'texte_id' => $ctx->texteConsentementLegacy(),
            'accorde' => true,
            'moyen_recueil' => MoyenRecueil::Autre,
            'source' => SourceConsentement::ImportLegacy,
            'recueilli_le' => $modele->created_at ?? now(),
        ])->save();
    }

    /** @param array<string, mixed> $ligne */
    private function naissance(ContexteImport $ctx, array $ligne, int $id): ?Carbon
    {
        $brut = Normaliseur::texte($ligne['dob'] ?? null);
        $date = Normaliseur::date($brut);
        if ($brut !== null && $date === null && ! str_starts_with($brut, '0000')) {
            $ctx->anomalie($this->table(), $id, 'date_invalide', GraviteAnomalie::Avertissement, 'Date de naissance invalide ou future : non reprise.', ['dob']);
        } elseif ($brut !== null && $date === null) {
            $ctx->anomalie($this->table(), $id, 'date_invalide', GraviteAnomalie::Avertissement, 'Date de naissance nulle : non reprise.', ['dob']);
        }

        return ($ctx->anonymise && $date !== null) ? $ctx->anonymiseur->dateNaissance('profile', $id, $date) : $date;
    }

    /** @param array<string, mixed> $ligne */
    private function email(ContexteImport $ctx, array $ligne, int $id): ?string
    {
        $brut = Normaliseur::texte($ligne['email'] ?? null);
        $email = Normaliseur::email($brut);
        if ($email === null && $brut !== null) {
            $ctx->anomalie($this->table(), $id, 'email_invalide', GraviteAnomalie::Avertissement, 'Adresse e-mail invalide : non reprise.', ['email']);
        }

        return $email ?? $this->emailsComptes[(int) ($ligne['id_user'] ?? 0)] ?? null;
    }

    /** @param array<string, mixed> $ligne */
    private function telephone(ContexteImport $ctx, array $ligne, int $id): ?string
    {
        $brut = Normaliseur::texte($ligne['phone_number'] ?? null);
        $telephone = Normaliseur::telephone($brut);
        if ($telephone === null && $brut !== null) {
            $ctx->anomalie($this->table(), $id, 'telephone_invalide', GraviteAnomalie::Avertissement, 'Numéro de téléphone invalide : non repris.', ['phone_number']);
        }

        return $telephone;
    }
}

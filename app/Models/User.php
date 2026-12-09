<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\Genre;
use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Notifications\ReinitialisationMotDePasse;
use App\Services\Parametres\Parametres;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Personnel de BESYP (admin, pair éducateur). La victime n'a pas de compte.
 *
 * @property int $id
 * @property string $ulid
 * @property string $prenom
 * @property string $nom
 * @property string $email
 * @property StatutUtilisateur $statut
 * @property Genre $genre
 * @property ?string $password
 * @property int $connexions_echouees
 * @property ?Carbon $verrouille_jusqua
 * @property ?Carbon $email_verified_at
 * @property ?Carbon $two_factor_confirmed_at
 * @property ?Carbon $last_seen_at
 * @property ?Carbon $formation_mineurs_validee_le
 * @property ?string $two_factor_secret
 *
 * Mass assignment volontairement restreint : statut, rôle, 2FA et verrouillage ne sont JAMAIS assignables en masse.
 */
#[Fillable(['prenom', 'nom', 'telephone', 'ville', 'pays'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->ulid ??= (string) Str::ulid();
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'verrouille_jusqua' => 'datetime',
            'last_seen_at' => 'datetime',
            'engagement_accepte_le' => 'datetime',
            'formation_mineurs_validee_le' => 'datetime',
            'password' => 'hashed',
            'adresse' => 'encrypted',
            'statut' => StatutUtilisateur::class,
            'genre' => Genre::class,
        ];
    }

    /** Identifiant public dans les URL : ulid, jamais l'id séquentiel. */
    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function estActif(): bool
    {
        return $this->statut === StatutUtilisateur::Actif;
    }

    public function estAdmin(): bool
    {
        return $this->hasAnyRole([RoleUtilisateur::Admin->value, RoleUtilisateur::SuperAdmin->value]);
    }

    public function estPair(): bool
    {
        return $this->hasRole(RoleUtilisateur::Pair->value);
    }

    public function aDoubleFacteur(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** 2FA obligatoire pour les administrateurs ; pour les pairs, selon le paramètre `securite.double_facteur_pairs` (recommandée par défaut). */
    public function doitActiverDoubleFacteur(): bool
    {
        if ($this->aDoubleFacteur()) {
            return false;
        }

        return $this->estAdmin() || ($this->estPair() && app(Parametres::class)->texte('securite.double_facteur_pairs', 'recommande') === 'obligatoire');
    }

    /** @param  Builder<User>  $requete */
    public function scopePairs(Builder $requete): void
    {
        $requete->role(RoleUtilisateur::Pair->value);
    }

    /** Invitation non acceptée : compte créé par un administrateur, sans mot de passe. */
    public function invitationEnAttente(): bool
    {
        return $this->statut === StatutUtilisateur::EnAttente && $this->password === null;
    }

    /** @return MorphOne<PieceJointe, $this> */
    public function photoProfil(): MorphOne
    {
        return $this->morphOne(PieceJointe::class, 'attachable')->where('type', 'photo');
    }

    /** @return HasMany<Victime, $this> */
    public function victimesReferent(): HasMany
    {
        return $this->hasMany(Victime::class, 'pair_referent_id');
    }

    /** @return HasMany<Cas, $this> */
    public function casResponsable(): HasMany
    {
        return $this->hasMany(Cas::class, 'pair_responsable_id');
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    public function libelleRole(): string
    {
        $role = $this->loadMissing('roles')->roles->pluck('name')->first();

        return $role ? (RoleUtilisateur::tryFrom($role)?->libelle() ?? $role) : 'Sans rôle';
    }

    /** Lien envoyé en file d'attente : la réponse HTTP ne dépend pas de la rapidité du SMTP (pas d'énumération par le temps). */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ReinitialisationMotDePasse($token));
    }
}

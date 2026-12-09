<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\Genre;
use App\Domain\Enums\SituationMatrimoniale;
use App\Domain\Enums\TrancheAge;
use App\Domain\Rules\CalculTrancheAge;
use App\Models\Concerns\AUnUlid;
use App\Services\Chiffrement\Empreintes;
use App\Services\Numerotation\GenerateurNumero;
use App\Services\Parametres\Parametres;
use Carbon\CarbonImmutable;
use Database\Factories\VictimeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Victime ou bénéficiaire accompagnée. N'a aucun compte (D-06). Les champs d'identité sont chiffrés ;
 * les empreintes HMAC (`nom_hash`, `telephone_hash`, `email_hash`) permettent la recherche exacte et les doublons.
 *
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property int $pair_referent_id
 * @property string $prenom
 * @property string $nom
 * @property ?string $nom_hash
 * @property Genre $genre
 * @property ?string $date_naissance
 * @property ?int $annee_naissance
 * @property TrancheAge $tranche_age
 * @property SituationMatrimoniale $situation_matrimoniale
 * @property ?string $profession
 * @property ?string $telephone
 * @property ?string $telephone_hash
 * @property ?string $email
 * @property ?string $email_hash
 * @property ?string $pays
 * @property ?string $ville
 * @property ?string $region
 * @property ?string $adresse
 * @property ?string $photo_chemin
 * @property ?string $orientation_sexuelle
 * @property ?string $identite_genre
 * @property ?array<string, mixed> $representant_legal
 * @property ?array<string, mixed> $contexte_protection
 * @property bool $consentement_actif
 * @property bool $a_verifier
 * @property ?Carbon $anonymise_le
 * @property ?Carbon $retention_jusqua
 * @property ?string $motif_suppression
 * @property ?int $legacy_id
 * @property ?Carbon $created_at
 * @property-read User $pairReferent
 *
 * Seuls les champs d'identité et de contexte sont assignables en masse ; référent, code, consentement et marqueurs passent par les Actions.
 */
#[Fillable([
    'prenom', 'nom', 'genre', 'date_naissance', 'tranche_age', 'situation_matrimoniale', 'profession', 'telephone', 'email',
    'pays', 'ville', 'region', 'adresse', 'orientation_sexuelle', 'identite_genre', 'representant_legal', 'contexte_protection',
])]
class Victime extends Model
{
    /** @use HasFactory<VictimeFactory> */
    use AUnUlid, HasFactory, SoftDeletes;

    protected $table = 'victimes';

    /** Valeurs par défaut identiques à celles de la base, pour qu'un modèle neuf soit cohérent avant enregistrement. */
    protected $attributes = [
        'genre' => 'non_precise',
        'tranche_age' => 'non_precise',
        'situation_matrimoniale' => 'non_precise',
        'consentement_actif' => false,
        'a_verifier' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (Victime $victime): void {
            $victime->code ??= app(GenerateurNumero::class)->suivant(GenerateurNumero::VICTIME, (int) ($victime->created_at ?? now())->format('Y'));
        });

        static::saving(function (Victime $victime): void {
            $victime->deriverAge();
            $victime->calculerEmpreintes();
            $victime->ecarterDonneesSensiblesDuMineur();
        });
    }

    protected function casts(): array
    {
        return [
            'prenom' => 'encrypted',
            'nom' => 'encrypted',
            'date_naissance' => 'encrypted',
            'telephone' => 'encrypted',
            'email' => 'encrypted',
            'adresse' => 'encrypted',
            'orientation_sexuelle' => 'encrypted',
            'identite_genre' => 'encrypted',
            'representant_legal' => 'encrypted:array',
            'contexte_protection' => 'encrypted:array',
            'genre' => Genre::class,
            'tranche_age' => TrancheAge::class,
            'situation_matrimoniale' => SituationMatrimoniale::class,
            'consentement_actif' => 'boolean',
            'a_verifier' => 'boolean',
            'anonymise_le' => 'datetime',
            'retention_jusqua' => 'date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pairReferent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pair_referent_id');
    }

    /** @return HasMany<Cas, $this> */
    public function cas(): HasMany
    {
        return $this->hasMany(Cas::class, 'victime_id');
    }

    /** @return HasMany<Consentement, $this> */
    public function consentements(): HasMany
    {
        return $this->hasMany(Consentement::class, 'victime_id')->orderBy('recueilli_le')->orderBy('id');
    }

    /** @return MorphMany<PieceJointe, $this> */
    public function piecesJointes(): MorphMany
    {
        return $this->morphMany(PieceJointe::class, 'attachable');
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    /** Initiales pour les listes et notifications (jamais l'identité complète d'un mineur). */
    public function initiales(): string
    {
        return mb_strtoupper(mb_substr($this->prenom, 0, 1).mb_substr($this->nom, 0, 1));
    }

    public function estMineur(): bool
    {
        return $this->tranche_age->estMineur();
    }

    public function dateNaissance(): ?CarbonImmutable
    {
        return $this->date_naissance ? CarbonImmutable::parse($this->date_naissance) : null;
    }

    /** Un dossier de mineur n'est ouvert qu'aux admins habilités et aux pairs formés (PROPOSITION_MINEURS §4). */
    public static function peutConsulterMineurs(User $user): bool
    {
        return $user->can('victimes.consulter_mineurs') || ($user->estPair() && $user->formation_mineurs_validee_le !== null);
    }

    /**
     * Périmètre de lecture : un pair ne voit que ses victimes, un admin toutes ; les mineurs exigent l'habilitation.
     *
     * @param  Builder<Victime>  $requete
     */
    public function scopeVisiblePar(Builder $requete, User $user): void
    {
        if (! $user->estAdmin()) {
            $requete->where('pair_referent_id', $user->id);
        }
        if (! self::peutConsulterMineurs($user)) {
            $requete->whereNotIn('tranche_age', self::tranchesMineures());
        }
    }

    /**
     * Recherche de liste : code, ville (partielle) ou nom EXACT (« Prénom Nom » dans un sens ou dans l'autre, par empreinte :
     * les noms sont chiffrés, donc ni triables ni cherchables en partie).
     *
     * @param  Builder<Victime>  $requete
     */
    public function scopeRechercher(Builder $requete, string $terme): void
    {
        $terme = trim($terme);
        if ($terme === '') {
            return;
        }
        $motif = '%'.addcslashes($terme, '%_\\').'%';
        $empreintes = [];
        $mots = array_slice(preg_split('/\s+/', $terme, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6);
        if (count($mots) >= 2) {
            $calculateur = Empreintes::depuisConfiguration();
            for ($i = 1; $i < count($mots); $i++) {
                $debut = implode(' ', array_slice($mots, 0, $i));
                $fin = implode(' ', array_slice($mots, $i));
                foreach ([[$debut, $fin], [$fin, $debut]] as [$prenom, $nom]) {
                    $h = $calculateur->nom($prenom, $nom);
                    if ($h !== null) {
                        $empreintes[] = $h;
                    }
                }
            }
        }
        $requete->where(function (Builder $w) use ($motif, $empreintes): void {
            $w->where('code', 'like', $motif)->orWhere('ville', 'like', $motif);
            if ($empreintes !== []) {
                $w->orWhereIn('nom_hash', array_values(array_unique($empreintes)));
            }
        });
    }

    /** @param Builder<Victime> $requete */
    public function scopeAvecNom(Builder $requete, string $prenom, string $nom): void
    {
        $empreinte = Empreintes::depuisConfiguration()->nom($prenom, $nom);
        $empreinte === null ? $requete->whereRaw('1 = 0') : $requete->where('nom_hash', $empreinte);
    }

    /** @param Builder<Victime> $requete */
    public function scopeAvecTelephone(Builder $requete, string $telephone): void
    {
        $empreinte = Empreintes::depuisConfiguration()->telephone($telephone);
        $empreinte === null ? $requete->whereRaw('1 = 0') : $requete->where('telephone_hash', $empreinte);
    }

    /** @param Builder<Victime> $requete */
    public function scopeAvecEmail(Builder $requete, string $email): void
    {
        $empreinte = Empreintes::depuisConfiguration()->email($email);
        $empreinte === null ? $requete->whereRaw('1 = 0') : $requete->where('email_hash', $empreinte);
    }

    /** @return list<string> */
    public static function tranchesMineures(): array
    {
        return [TrancheAge::Moins15->value, TrancheAge::De15A17->value];
    }

    /** Tranche d'âge qui sera retenue : calculée depuis la date de naissance si elle est connue, sinon celle déclarée. */
    public function trancheCalculee(): TrancheAge
    {
        $naissance = $this->dateNaissance();
        if ($naissance === null) {
            return $this->tranche_age;
        }

        return self::trancheDepuis($naissance);
    }

    public static function trancheDepuis(?CarbonImmutable $naissance): TrancheAge
    {
        $parametres = app(Parametres::class);
        $regle = new CalculTrancheAge(
            $parametres->entier('victimes.age_majorite', (int) config('besypo.victimes.age_majorite')) ?? 18,
            $parametres->entier('victimes.age_jeune_enfant', (int) config('besypo.victimes.age_jeune_enfant')) ?? 15,
        );

        return $regle->depuis($naissance, now());
    }

    private function deriverAge(): void
    {
        if (! $this->isDirty('date_naissance') || $this->date_naissance === null) {
            return;
        }
        $naissance = $this->dateNaissance();
        $this->annee_naissance = $naissance?->year;
        $this->tranche_age = self::trancheDepuis($naissance);
    }

    private function calculerEmpreintes(): void
    {
        $empreintes = Empreintes::depuisConfiguration();
        if ($this->isDirty(['prenom', 'nom']) || $this->nom_hash === null) {
            $this->nom_hash = $empreintes->nom($this->prenom, $this->nom);
        }
        if ($this->isDirty('telephone') || ($this->telephone !== null && $this->telephone_hash === null)) {
            $this->telephone_hash = $empreintes->telephone($this->telephone);
        }
        if ($this->isDirty('email') || ($this->email !== null && $this->email_hash === null)) {
            $this->email_hash = $empreintes->email($this->email);
        }
    }

    /** Orientation et identité de genre ne sont jamais conservées pour un mineur (D-07, PROPOSITION_MINEURS §5). */
    private function ecarterDonneesSensiblesDuMineur(): void
    {
        if ($this->estMineur()) {
            $this->orientation_sexuelle = null;
            $this->identite_genre = null;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\PrioriteCas;
use App\Domain\Enums\StatutCas;
use App\Models\Concerns\AUnUlid;
use App\Services\Numerotation\GenerateurNumero;
use Database\Factories\CasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Cas (dossier) rattaché à une victime. Le numéro CAS-AAAA-NNNNN est attribué à la création sous verrou (RG-020).
 *
 * @property int $id
 * @property string $ulid
 * @property string $numero
 * @property ?string $numero_legacy
 * @property int $victime_id
 * @property int $pair_responsable_id
 * @property int $categorie_id
 * @property int $type_violence_id
 * @property StatutCas $statut
 * @property PrioriteCas $priorite
 * @property Carbon $date_faits
 * @property ?string $heure_faits
 * @property ?string $lieu
 * @property bool $danger_imminent
 * @property bool $sans_consentement
 * @property string $recit
 * @property ?string $mesures_protection
 * @property ?array<string, mixed> $signalement
 * @property Carbon $ouvert_le
 * @property ?Carbon $clos_le
 * @property ?Carbon $derniere_activite_le
 * @property ?string $motif_suppression
 * @property ?int $legacy_id
 * @property-read Victime $victime
 * @property-read User $pairResponsable
 * @property-read CategorieCas $categorie
 * @property-read TypeViolence $typeViolence
 */
#[Fillable(['date_faits', 'heure_faits', 'lieu', 'recit', 'priorite', 'danger_imminent', 'mesures_protection'])]
class Cas extends Model
{
    /** @use HasFactory<CasFactory> */
    use AUnUlid, HasFactory, SoftDeletes;

    protected $table = 'cas';

    protected $attributes = ['statut' => 'ouvert', 'priorite' => 'normale', 'danger_imminent' => false, 'sans_consentement' => false];

    protected static function booted(): void
    {
        static::creating(function (Cas $cas): void {
            $cas->ouvert_le ??= now();
            $cas->numero ??= app(GenerateurNumero::class)->suivant(GenerateurNumero::CAS, (int) $cas->ouvert_le->format('Y'));
        });
    }

    protected function casts(): array
    {
        return [
            'recit' => 'encrypted',
            'mesures_protection' => 'encrypted',
            'signalement' => 'encrypted:array',
            'danger_imminent' => 'boolean',
            'sans_consentement' => 'boolean',
            'statut' => StatutCas::class,
            'priorite' => PrioriteCas::class,
            'date_faits' => 'date',
            'ouvert_le' => 'datetime',
            'clos_le' => 'datetime',
            'derniere_activite_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<Victime, $this> */
    public function victime(): BelongsTo
    {
        return $this->belongsTo(Victime::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function pairResponsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pair_responsable_id');
    }

    /** @return BelongsTo<CategorieCas, $this> */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieCas::class, 'categorie_id');
    }

    /** @return BelongsTo<TypeViolence, $this> */
    public function typeViolence(): BelongsTo
    {
        return $this->belongsTo(TypeViolence::class, 'type_violence_id');
    }

    /** @return BelongsToMany<TypeService, $this> */
    public function typesService(): BelongsToMany
    {
        return $this->belongsToMany(TypeService::class, 'cas_types_service', 'cas_id', 'type_service_id');
    }

    /** @return HasMany<SuiviCas, $this> */
    public function suivis(): HasMany
    {
        return $this->hasMany(SuiviCas::class, 'cas_id')->orderBy('date_suivi')->orderBy('id');
    }

    /** @return HasMany<DerogationConsentement, $this> */
    public function derogations(): HasMany
    {
        return $this->hasMany(DerogationConsentement::class, 'cas_id')->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<AttributionCas, $this> */
    public function attributions(): HasMany
    {
        return $this->hasMany(AttributionCas::class, 'cas_id')->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<Conversation, $this> */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'cas_id');
    }

    /** @return MorphMany<PieceJointe, $this> */
    public function piecesJointes(): MorphMany
    {
        return $this->morphMany(PieceJointe::class, 'attachable');
    }

    /**
     * Un pair ne voit que les cas dont il est responsable ; les cas de mineurs exigent l'habilitation.
     *
     * @param  Builder<Cas>  $requete
     */
    public function scopeVisiblePar(Builder $requete, User $user): void
    {
        if (! $user->estAdmin()) {
            $requete->where('pair_responsable_id', $user->id);
        }
        if (! Victime::peutConsulterMineurs($user)) {
            $requete->whereDoesntHave('victime', fn (Builder $q) => $q->whereIn('tranche_age', Victime::tranchesMineures()));
        }
    }

    /** Seuils (en jours) proposés par le filtre « sans suivi » de la liste ; le tableau de bord n'en utilise que ceux-là pour que son lien donne le même nombre. */
    public const SANS_SUIVI_JOURS = ['7', '15', '30', '60'];

    /**
     * Cas non terminés sans activité (suivi ou ouverture) depuis plus de `$jours` jours : définition UNIQUE de « cas à relancer »,
     * partagée par la liste (filtre « sans suivi »), le tableau de bord et ses compteurs.
     *
     * @param  Builder<Cas>  $requete
     */
    public function scopeSansActiviteDepuis(Builder $requete, int $jours): void
    {
        $requete->whereIn('statut', StatutCas::valeursNonFinales())
            ->whereRaw('coalesce(derniere_activite_le, ouvert_le) < ?', [now()->subDays($jours)->format('Y-m-d H:i:s')]);
    }
}

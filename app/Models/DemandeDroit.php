<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\StatutDroit;
use App\Domain\Enums\TypeDroit;
use App\Services\Numerotation\GenerateurNumero;
use Database\Factories\DemandeDroitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Demande d'exercice d'un droit (accès, rectification, effacement, opposition) : réponse sous 30 jours (RG-042).
 *
 * @property int $id
 * @property string $reference
 * @property ?int $victime_id
 * @property TypeDroit $type
 * @property StatutDroit $statut
 * @property Carbon $recue_le
 * @property Carbon $echeance_le
 * @property ?int $traite_par_id
 * @property bool $identite_verifiee
 * @property ?string $notes
 */
class DemandeDroit extends Model
{
    /** @use HasFactory<DemandeDroitFactory> */
    use HasFactory;

    protected $table = 'demandes_droits';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::creating(function (DemandeDroit $demande): void {
            $demande->recue_le ??= now();
            $demande->echeance_le ??= Carbon::parse($demande->recue_le)->addDays(30)->startOfDay();
            $demande->reference ??= app(GenerateurNumero::class)->suivant(GenerateurNumero::DROIT, (int) Carbon::parse($demande->recue_le)->format('Y'));
        });
    }

    protected function casts(): array
    {
        return [
            'type' => TypeDroit::class,
            'statut' => StatutDroit::class,
            'recue_le' => 'datetime',
            'echeance_le' => 'date',
            'traitee_le' => 'datetime',
            'identite_verifiee' => 'boolean',
            'notes' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Victime, $this> */
    public function victime(): BelongsTo
    {
        return $this->belongsTo(Victime::class)->withTrashed();
    }
}

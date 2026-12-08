<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\TypePieceJointe;
use App\Models\Concerns\AUnUlid;
use Database\Factories\PieceJointeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Fichier sur disque privé, rattaché à une victime, un cas ou un utilisateur (morph map).
 * Le nom d'origine est chiffré et ne sert jamais de chemin ; le téléchargement passe par un contrôleur autorisé.
 *
 * @property int $id
 * @property string $ulid
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $nom_original
 * @property string $chemin
 * @property string $mime
 * @property int $taille
 * @property string $sha256
 * @property TypePieceJointe $type
 * @property ?int $ajoute_par_id
 */
class PieceJointe extends Model
{
    /** @use HasFactory<PieceJointeFactory> */
    use AUnUlid, HasFactory, SoftDeletes;

    protected $table = 'pieces_jointes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['nom_original' => 'encrypted', 'taille' => 'integer', 'type' => TypePieceJointe::class];
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function ajoutePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ajoute_par_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Paramètre applicatif modifiable (aucun secret : ils vivent dans .env).
 *
 * @property string $cle
 * @property string $groupe
 * @property ?string $valeur
 * @property string $type
 * @property ?Carbon $updated_at
 */
class Parametre extends Model
{
    public const CREATED_AT = null;

    public $incrementing = false;

    protected $table = 'parametres';

    protected $primaryKey = 'cle';

    protected $keyType = 'string';

    protected $guarded = ['*'];
}

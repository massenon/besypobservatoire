<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TypeServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Service rendu à la victime (informations utiles, écoute et conseils, consultations). */
class TypeService extends Referentiel
{
    /** @use HasFactory<TypeServiceFactory> */
    use HasFactory;

    protected $table = 'types_service';

    /** @return BelongsToMany<Cas, $this> */
    public function cas(): BelongsToMany
    {
        return $this->belongsToMany(Cas::class, 'cas_types_service', 'type_service_id', 'cas_id');
    }

    public function estUtilise(): bool
    {
        return $this->cas()->withTrashed()->exists();
    }
}

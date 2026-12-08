<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/** Identifiant public non devinable : l'id séquentiel n'apparaît jamais dans une URL (SEC-C4). */
trait AUnUlid
{
    protected static function bootAUnUlid(): void
    {
        static::creating(function ($modele): void {
            $modele->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}

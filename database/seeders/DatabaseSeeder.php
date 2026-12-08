<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            ParametresSeeder::class,
            ReferentielsSeeder::class,
            TexteConsentementSeeder::class,
        ]);

        // Comptes de démonstration : uniquement en local, jamais ailleurs.
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}

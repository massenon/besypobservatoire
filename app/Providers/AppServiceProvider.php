<?php

declare(strict_types=1);

namespace App\Providers;

use App\Listeners\JournaliserEvenementsSecurite;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // N+1 = exception en dev et en test (PERFORMANCE_LOAD_FAST R-P15).
        Model::preventLazyLoading(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceHttps();
        }

        // Politique de mot de passe : 12 caractères minimum, contrôle de fuite désactivable hors ligne.
        Password::defaults(function () {
            $regle = Password::min((int) config('besypo.password.longueur_min'))->max(128);

            return config('besypo.password.verifier_fuites') ? $regle->uncompromised(3) : $regle;
        });

        // Le super administrateur passe toutes les autorisations (matrice : il possède de toute façon toutes les permissions).
        Gate::before(fn (?User $user) => $user?->hasRole('super_admin') ? true : null);

        Event::subscribe(JournaliserEvenementsSecurite::class);
    }
}

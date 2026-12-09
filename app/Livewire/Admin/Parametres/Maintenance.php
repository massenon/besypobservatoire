<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Parametres;

use App\Models\Parametre;
use App\Services\Journal\Journal;
use App\Services\Systeme\EtatFile;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Onglet « Maintenance » : version, sauvegardes, files (lecture seule) et mode maintenance. L'activation exige le mot de passe de
 * l'administrateur ; il garde l'accès par un cookie de contournement, tous les autres reçoivent la page 503.
 */
class Maintenance extends Component
{
    use AuthorizesRequests;

    public function mount(): void
    {
        $this->authorize('viewAny', Parametre::class);
    }

    /** @param array<string, mixed> $valeurs */
    public function activer(array $valeurs = []): void
    {
        $this->authorize('update', Parametre::class);
        $acteur = auth()->user();
        abort_if($acteur === null, 401);
        $cle = 'maintenance:'.$acteur->id;
        $mot = is_string($valeurs['motDePasse'] ?? null) ? $valeurs['motDePasse'] : '';
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->dispatch('toast', type: 'error', message: 'Trop d\'essais. Réessayez dans quelques minutes.');

            return;
        }
        if ($mot === '' || ! Hash::check($mot, (string) $acteur->password)) {
            RateLimiter::hit($cle, 900);
            $this->dispatch('toast', type: 'error', message: 'Mot de passe incorrect : la maintenance n\'est pas activée.');

            return;
        }
        RateLimiter::clear($cle);

        $mode = app(MaintenanceMode::class);
        if ($mode->active()) {
            return;
        }
        $secret = Str::random(40);
        $mode->activate(['retry' => 60, 'refresh' => null, 'secret' => $secret, 'status' => 503, 'template' => null, 'redirect' => null]);
        Cookie::queue(MaintenanceModeBypassCookie::create($secret));
        Journal::gestion('parametres', 'maintenance.activee', $acteur);
        $this->dispatch('toast', type: 'warning', message: 'Maintenance activée : seuls les administrateurs connectés sur ce navigateur gardent l\'accès.');
    }

    /** @param array<string, mixed> $valeurs */
    public function desactiver(array $valeurs = []): void
    {
        $this->authorize('update', Parametre::class);
        app(MaintenanceMode::class)->deactivate();
        Journal::gestion('parametres', 'maintenance.desactivee', auth()->user());
        $this->dispatch('toast', type: 'success', message: 'Maintenance désactivée.');
    }

    public function render(): View
    {
        $sauvegarde = null;
        $dossier = storage_path('app/backups');
        if (is_dir($dossier)) {
            $dernier = collect(File::files($dossier))->sortByDesc(fn ($f) => $f->getMTime())->first();
            $sauvegarde = $dernier !== null ? Carbon::createFromTimestamp($dernier->getMTime()) : null;
        }

        return view('livewire.admin.parametres.maintenance', [
            'peutModifier' => (bool) auth()->user()?->can('update', Parametre::class),
            'active' => app(MaintenanceMode::class)->active(),
            'versionApp' => (string) config('app.version', 'non définie'),
            'versions' => ['Laravel' => app()->version(), 'PHP' => PHP_VERSION],
            'environnement' => (string) config('app.env'),
            'sauvegarde' => $sauvegarde,
            'file' => app(EtatFile::class)->lire(),
        ]);
    }
}

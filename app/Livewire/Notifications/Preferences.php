<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Models\User;
use App\Services\Journal\Journal;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * EX-NTF-03 : préférences de notification de l'utilisateur connecté (un interrupteur par événement et par canal). Les événements de
 * sécurité sont affichés mais non modifiables. Enregistré pour l'utilisateur connecté seulement (aucun identifiant en paramètre).
 */
#[Layout('layouts.app', ['breadcrumb' => [['label' => 'Notifications', 'url' => '/notifications'], ['label' => 'Préférences']]])]
#[Title('Préférences de notification')]
class Preferences extends Component
{
    /**
     * Choix par événement. Clés = code dont les points sont remplacés par `__` (un point serait lu comme un chemin par wire:model).
     *
     * @var array<string, array{base: bool, mail: bool}>
     */
    public array $choix = [];

    public function mount(PreferencesNotifications $service): void
    {
        abort_unless($this->acteur()->can('notifications.voir'), 403);
        foreach ($service->pourUtilisateur($this->acteur()) as $code => $def) {
            $this->choix[self::cle($code)] = ['base' => $def['base'], 'mail' => $def['mail']];
        }
    }

    public function enregistrer(PreferencesNotifications $service): void
    {
        $parCode = [];
        foreach (array_keys($service->pourUtilisateur($this->acteur())) as $code) {
            $parCode[$code] = $this->choix[self::cle($code)] ?? [];
        }
        $service->enregistrer($this->acteur(), $parCode);
        Journal::gestion('compte', 'notifications.preferences_modifiees', $this->acteur(), $this->acteur());
        $this->dispatch('toast', type: 'success', message: 'Préférences enregistrées.');
    }

    public static function cle(string $code): string
    {
        return str_replace('.', '__', $code);
    }

    public function render(PreferencesNotifications $service): View
    {
        return view('livewire.notifications.preferences', ['definitions' => $service->pourUtilisateur($this->acteur())]);
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}

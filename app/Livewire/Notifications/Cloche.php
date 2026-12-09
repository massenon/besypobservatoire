<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Models\User;
use App\Services\Messagerie\CompteursNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Cloche de la barre du haut (SCR-NTF-01) : compteur de non lues et cinq dernières notifications. Actualisée par un sondage de 30 s
 * côté navigateur, suspendu quand l'onglet est masqué (messagerie.js). Diffuse aussi le compteur de messages non lus à la barre
 * latérale (événement `compteurs`) : un seul sondage, deux requêtes agrégées. Aucune donnée de personne accompagnée.
 */
class Cloche extends Component
{
    #[Locked]
    public bool $ouvert = false;

    public function deplier(): void
    {
        $this->ouvert = ! $this->ouvert;
    }

    public function fermer(): void
    {
        $this->ouvert = false;
    }

    #[On('conversation-lue')]
    public function actualiser(): void
    {
        $acteur = $this->acteur();
        $compteurs = app(CompteursNavigation::class);
        $compteurs->oublier();
        $this->dispatch('compteurs', messages: $compteurs->messagesNonLus($acteur));
    }

    /** Ouvre la notification : la marque lue puis va à sa cible (route protégée par Policy : 404 sans droit). */
    public function ouvrir(string $id): void
    {
        $notification = $this->acteur()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();
        $url = Centre::urlSure($notification);
        $this->ouvert = false;
        if ($url !== null) {
            $this->redirect($url, navigate: true);
        }
    }

    public function render(): View
    {
        $acteur = $this->acteur();
        abort_unless($acteur->can('notifications.voir'), 403);
        $compteurs = app(CompteursNavigation::class);
        /** @var Collection<int, DatabaseNotification> $recentes */
        $recentes = $this->ouvert ? $acteur->notifications()->limit(5)->get() : collect();

        return view('livewire.notifications.cloche', ['nonLues' => $compteurs->notificationsNonLues($acteur), 'recentes' => $recentes]);
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}

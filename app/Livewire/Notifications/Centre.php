<?php

declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Livewire\Concerns\AvecTableauServeur;
use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * SCR-NTF-01 : centre de notifications de l'utilisateur CONNECTÉ (toute requête est bornée à `notifiable = moi` : l'identifiant
 * d'une notification d'un autre compte donne 404). Filtre lu/non lu, type, recherche, marquer lu/non lu, tout marquer lu, supprimer.
 */
#[Layout('layouts.app', ['breadcrumb' => [['label' => 'Notifications']]])]
#[Title('Notifications')]
class Centre extends Component
{
    use AvecTableauServeur;

    private const PAR_PAGE = 20;

    #[Url(as: 'etat', except: '')]
    public string $etat = '';

    #[Url(as: 'type', except: '')]
    public string $type = '';

    public function mount(): void
    {
        abort_unless($this->acteur()->can('notifications.voir'), 403);
    }

    public function updatedEtat(): void
    {
        $this->etat = $this->etat === 'non_lues' ? 'non_lues' : '';
        $this->resetPage();
    }

    public function updatedType(): void
    {
        if (! array_key_exists($this->type, (new PreferencesNotifications)->catalogue())) {
            $this->type = '';
        }
        $this->resetPage();
    }

    public function reinitialiser(): void
    {
        $this->reset('recherche', 'etat', 'type');
        $this->resetPage();
    }

    protected function colonnesTriables(): array
    {
        return ['created_at'];
    }

    public function marquerLue(string $id): void
    {
        abort_unless($this->acteur()->can('notifications.marquer_lu'), 403);
        $this->acteur()->notifications()->whereKey($id)->firstOrFail()->markAsRead();
        $this->dispatch('conversation-lue');
    }

    public function marquerNonLue(string $id): void
    {
        abort_unless($this->acteur()->can('notifications.marquer_lu'), 403);
        $this->acteur()->notifications()->whereKey($id)->firstOrFail()->forceFill(['read_at' => null])->save();
        $this->dispatch('conversation-lue');
    }

    public function toutMarquerLu(): void
    {
        abort_unless($this->acteur()->can('notifications.marquer_lu'), 403);
        $this->acteur()->unreadNotifications()->update(['read_at' => now()]);
        $this->dispatch('conversation-lue');
        $this->dispatch('toast', type: 'success', message: 'Toutes les notifications sont marquées comme lues.');
    }

    /** @param  array<string, mixed>  $valeurs */
    public function supprimer(string $id, array $valeurs = []): void
    {
        abort_unless($this->acteur()->can('notifications.supprimer'), 403);
        $this->acteur()->notifications()->whereKey($id)->firstOrFail()->delete();
        $this->dispatch('conversation-lue');
        $this->dispatch('toast', type: 'success', message: 'Notification supprimée.');
    }

    public function ouvrir(string $id): void
    {
        $notification = $this->acteur()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();
        $url = self::urlSure($notification);
        if ($url !== null) {
            $this->redirect($url, navigate: true);
        }
    }

    /**
     * Motif LIKE pour la colonne `data` (JSON texte : accents et guillemets y sont échappés). Les jokers saisis sont retirés ; le
     * terme est encodé comme le fait Laravel à l'enregistrement, donc « Bêta » retrouve « Bêta ».
     */
    private function motifJson(string $terme): string
    {
        $propre = str_replace(['%', '_', '\\'], '', $terme);

        return '%'.substr((string) json_encode($propre), 1, -1).'%';
    }

    /** URL interne enregistrée par l'application (jamais saisie par un utilisateur) ; toute autre adresse est ignorée. */
    public static function urlSure(DatabaseNotification $notification): ?string
    {
        $url = $notification->data['url'] ?? null;
        if (! is_string($url) || $url === '') {
            return null;
        }
        $base = rtrim((string) config('app.url'), '/');

        return str_starts_with($url, $base.'/') || str_starts_with($url, '/') ? $url : null;
    }

    public function render(): View
    {
        $acteur = $this->acteur();
        $terme = trim($this->recherche);
        $catalogue = (new PreferencesNotifications)->catalogue();
        if (! array_key_exists($this->type, $catalogue)) {
            $this->type = '';
        }
        $requete = $acteur->notifications()
            ->when($this->etat === 'non_lues', fn (Builder $q) => $q->whereNull('read_at'))
            ->when($this->type !== '', fn (Builder $q) => $q->where('data', 'like', '%"code":"'.$this->type.'"%'))
            ->when($terme !== '', fn (Builder $q) => $q->where('data', 'like', $this->motifJson($terme)));

        $liste = $requete->paginate(self::PAR_PAGE);

        return view('livewire.notifications.centre', [
            'liste' => $liste,
            'nonLues' => $acteur->unreadNotifications()->count(),
            'aujourdhui' => $acteur->notifications()->where('created_at', '>=', now()->startOfDay())->count(),
            'types' => collect($catalogue)->map(fn (array $d): string => $d['libelle'])->all(),
            'filtresActifs' => $this->etat !== '' || $this->type !== '' || $terme !== '',
        ]);
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire\Messagerie;

use App\Actions\Chat\CreerConversationInterne;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionChatRefusee;
use App\Livewire\Concerns\AvecTableauServeur;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Messagerie\CompteursNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * SCR-CHT-01 : messagerie INTERNE au personnel (D-06). Liste des conversations auxquelles l'utilisateur participe (triées par dernier
 * message, non lus, recherche par interlocuteur ou sujet) et fil de la conversation ouverte. Nouvelle conversation : un pair écrit
 * à un administrateur, un administrateur à un pair ou à un administrateur. Les archives importées ont leur propre écran (admins).
 */
#[Layout('layouts.app', ['breadcrumb' => [['label' => 'Messagerie']]])]
#[Title('Messagerie')]
class Index extends Component
{
    use AvecTableauServeur;

    private const PAR_PAGE = 25;

    /** Conversation ouverte (ulid de l'URL) ; relue sous le périmètre à chaque requête. */
    #[Locked]
    public ?string $conversation = null;

    #[Locked]
    public bool $dialogue = false;

    public string $destinataire = '';

    public string $sujet = '';

    public string $premierMessage = '';

    public ?string $erreur = null;

    public function mount(?string $conversation = null): void
    {
        abort_unless($this->acteur()->can('chat.consulter'), 403);
        if ($conversation !== null) {
            // 404 si l'utilisateur n'a pas le droit de lire cette conversation.
            Conversation::query()->lisiblesPar($this->acteur())->where('ulid', $conversation)->firstOrFail();
            $this->conversation = $conversation;
        }
    }

    public function ouvrirDialogue(): void
    {
        abort_unless($this->acteur()->can('chat.creer'), 403);
        $this->reset('destinataire', 'sujet', 'premierMessage', 'erreur');
        $this->resetValidation();
        $this->dialogue = true;
    }

    public function annuler(): void
    {
        $this->dialogue = false;
        $this->erreur = null;
    }

    public function creer(CreerConversationInterne $action): void
    {
        $acteur = $this->acteur();
        $cible = $this->destinatairesPossibles($acteur)->firstWhere('ulid', $this->destinataire);
        $this->erreur = null;
        try {
            if ($cible === null) {
                throw ActionChatRefusee::destinataireInvalide();
            }
            $conversation = $action->handle($acteur, $cible, $this->sujet, $this->premierMessage);
            $this->dialogue = false;
            $this->redirectRoute('messages.show', ['conversation' => $conversation->ulid], navigate: true);
        } catch (ActionChatRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    protected function colonnesTriables(): array
    {
        return ['dernier_message_le'];
    }

    public function render(): View
    {
        $acteur = $this->acteur();
        $recherche = trim($this->recherche);

        $requete = Conversation::query()->lisiblesPar($acteur)
            ->whereHas('participants', fn (Builder $p) => $p->where('users.id', $acteur->id))
            ->with(['participants:users.id,users.prenom,users.nom', 'cas:id,ulid,numero'])
            ->when($recherche !== '', function (Builder $q) use ($recherche): void {
                $motif = $this->motifLike($recherche);
                $q->where(fn (Builder $w) => $w->where('sujet', 'like', $motif)
                    ->orWhereHas('participants', fn (Builder $p) => $p->where(fn (Builder $n) => $n->where('prenom', 'like', $motif)->orWhere('nom', 'like', $motif)))
                    ->orWhereHas('cas', fn (Builder $c) => $c->where('numero', 'like', $motif)));
            })
            ->orderByRaw('dernier_message_le is null')->orderByDesc('dernier_message_le')->orderByDesc('conversations.id');

        /** @var LengthAwarePaginator<int, Conversation> $liste */
        $liste = $requete->paginate(self::PAR_PAGE);

        // Non lus par conversation : UNE requête pour toute la page.
        $ids = $liste->getCollection()->map(fn (Conversation $c): int => $c->id)->values()->all();
        $compteurs = app(CompteursNavigation::class);
        $nonLus = $compteurs->nonLusParConversation($acteur, $ids);

        return view('livewire.messagerie.index', [
            'liste' => $liste, 'nonLus' => $nonLus, 'acteur' => $acteur,
            'totalNonLus' => $compteurs->messagesNonLus($acteur),
            'peutCreer' => $acteur->can('chat.creer'),
            'archives' => $acteur->can('chat.archives_consulter'),
            'destinataires' => $this->dialogue ? $this->destinatairesPossibles($acteur) : collect(),
        ]);
    }

    /**
     * Qui peut recevoir une conversation : un pair écrit aux administrateurs actifs ; un administrateur à tout compte actif du personnel.
     *
     * @return Collection<int, User>
     */
    private function destinatairesPossibles(User $acteur): Collection
    {
        $roles = $acteur->estAdmin() ? ['admin', 'super_admin', 'pair'] : ['admin', 'super_admin'];

        return User::query()->role($roles)->with('roles')->where('statut', StatutUtilisateur::Actif->value)->where('users.id', '!=', $acteur->id)
            ->orderBy('prenom')->orderBy('nom')->get(['users.id', 'users.ulid', 'users.prenom', 'users.nom']);
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}

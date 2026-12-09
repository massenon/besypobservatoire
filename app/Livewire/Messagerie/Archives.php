<?php

declare(strict_types=1);

namespace App\Livewire\Messagerie;

use App\Livewire\Concerns\AvecTableauServeur;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Lecture des archives de chat IMPORTÉES du legacy (conversations `archive_victime`) : administrateurs habilités seulement, lecture
 * seule, jamais de réponse. Identification par le code anonyme de la personne (jamais son nom). Chaque ouverture d'une archive est
 * journalisée (sans contenu). Les archives de personnes mineures exigent l'habilitation « mineurs » (sinon 404).
 */
#[Layout('layouts.app', ['breadcrumb' => [['label' => 'Messagerie', 'url' => '/messages'], ['label' => 'Archives importées']]])]
#[Title('Archives de messagerie')]
class Archives extends Component
{
    use AvecTableauServeur;

    private const PAR_PAGE = 25;

    private const MESSAGES_PAR_PAGE = 50;

    #[Locked]
    public ?string $conversation = null;

    public function mount(?string $conversation = null): void
    {
        abort_unless($this->acteur()->can('chat.archives_consulter'), 404);
        if ($conversation !== null) {
            $this->ouvrir($conversation);
        }
    }

    public function ouvrir(string $ulid): void
    {
        $cible = $this->perimetre()->where('ulid', $ulid)->firstOrFail();
        $this->conversation = $cible->ulid;
        $this->resetPage('messages');
        Journal::gestion('chat', 'archive.consultee', $this->acteur(), $cible);
    }

    public function fermer(): void
    {
        $this->conversation = null;
    }

    protected function colonnesTriables(): array
    {
        return ['dernier_message_le'];
    }

    public function render(): View
    {
        $recherche = trim($this->recherche);
        $liste = $this->perimetre()->with('victime:id,code')->withCount('messages')
            ->when($recherche !== '', fn (Builder $q) => $q->whereHas('victime', fn (Builder $v) => $v->where('code', 'like', $this->motifLike($recherche))))
            ->orderByDesc('dernier_message_le')->orderByDesc('conversations.id')->paginate(self::PAR_PAGE);

        $ouverte = null;
        $messages = null;
        if ($this->conversation !== null) {
            $ouverte = $this->perimetre()->with('victime:id,code')->where('ulid', $this->conversation)->firstOrFail();
            $messages = Message::query()->with('auteur:id,prenom,nom')->where('conversation_id', $ouverte->id)
                ->orderBy('created_at')->orderBy('id')->paginate(self::MESSAGES_PAR_PAGE, pageName: 'messages');
        }

        return view('livewire.messagerie.archives', ['liste' => $liste, 'ouverte' => $ouverte, 'messages' => $messages]);
    }

    /** @return Builder<Conversation> */
    private function perimetre(): Builder
    {
        $acteur = $this->acteur();

        return Conversation::query()->archives()
            ->when(! Victime::peutConsulterMineurs($acteur), fn (Builder $q) => $q->whereDoesntHave('victime', fn (Builder $v) => $v->whereIn('tranche_age', Victime::tranchesMineures())));
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}

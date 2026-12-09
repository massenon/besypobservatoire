<?php

declare(strict_types=1);

namespace App\Livewire\Messagerie;

use App\Actions\Chat\EnvoyerMessage;
use App\Actions\Chat\MarquerConversationLue;
use App\Actions\Chat\MasquerMessage;
use App\Actions\Chat\OuvrirConversationCas;
use App\Domain\Enums\TypeConversation;
use App\Domain\Exceptions\ActionChatRefusee;
use App\Domain\Rules\ContenuMessage;
use App\Models\Cas;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * SCR-CHT-02 : fil de discussion INTERNE au personnel (jamais avec la victime), utilisé par la page Messagerie et par l'onglet
 * « Messages » de la fiche d'un cas. Texte brut (échappé, liens non cliquables), messages non supprimables, masquage par un administrateur.
 * Périmètre : conversation lisible de l'utilisateur ou cas visible, sinon 404 (même pour une action Livewire). Pour un cas, la
 * conversation est créée au premier message. Actualisation par sondage adaptatif côté navigateur (voir resources/js/messagerie.js).
 */
class Fil extends Component
{
    #[Locked]
    public ?string $conversationUlid = null;

    #[Locked]
    public ?string $casUlid = null;

    #[Locked]
    public int $fenetre = 0;

    public string $texte = '';

    public ?string $erreur = null;

    public function mount(?string $conversation = null, ?string $cas = null): void
    {
        $this->fenetre = (int) config('besypo.messagerie.fenetre_messages', 50);
        abort_unless($this->acteur()->can('chat.consulter'), 403);
        abort_if(($conversation === null) === ($cas === null), 404);
        $this->conversationUlid = $conversation;
        $this->casUlid = $cas;
        // Vérifie le périmètre dès l'ouverture (404 sinon).
        $this->resoudre();
    }

    public function plus(): void
    {
        $this->resoudre();
        $this->fenetre += (int) config('besypo.messagerie.fenetre_messages', 50);
    }

    public function envoyer(EnvoyerMessage $action, OuvrirConversationCas $ouvrir): void
    {
        $acteur = $this->acteur();
        [$conversation, $cas] = $this->resoudre();
        $this->erreur = null;
        try {
            if ($conversation === null) {
                abort_if($cas === null, 404);
                $conversation = $ouvrir->handle($cas, $acteur);
            }
            $action->handle($conversation, $acteur, $this->texte);
            $this->texte = '';
            $this->dispatch('conversation-lue');
        } catch (ActionChatRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    /**
     * Point d'entrée du masquage confirmé par SweetAlert2 : (message, valeurs de la fenêtre).
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function masquerConfirme(int $message, array $valeurs = []): void
    {
        $this->basculerMasquage($message, true, is_string($valeurs['motif'] ?? null) ? $valeurs['motif'] : '');
    }

    /** @param  array<string, mixed>  $valeurs */
    public function retablirConfirme(int $message, array $valeurs = []): void
    {
        $this->basculerMasquage($message, false, '');
    }

    public function render(): View
    {
        $acteur = $this->acteur();
        [$conversation, $cas] = $this->resoudre();

        $messages = collect();
        $plusAnciens = false;
        $lectureDeLAutre = null;
        $titre = $cas !== null ? 'Messages du cas '.$cas->numero : 'Conversation';
        $participants = collect();
        if ($conversation !== null) {
            $lignes = Message::query()->with('auteur.roles')->where('conversation_id', $conversation->id)
                ->orderByDesc('created_at')->orderByDesc('id')->limit($this->fenetre + 1)->get();
            $plusAnciens = $lignes->count() > $this->fenetre;
            $messages = $lignes->take($this->fenetre)->reverse()->values();

            $participants = $conversation->participants()->get(['users.id', 'users.prenom', 'users.nom']);
            $lectures = $conversation->lectures();
            $lectureDeLAutre = collect($lectures)->except([$acteur->id])->filter()->max();
            $titre = $conversation->sujet ?? $titre;

            $dernierLu = $lectures[$acteur->id] ?? null;
            $nonLu = $messages->contains(fn (Message $m): bool => $m->user_id !== $acteur->id && ($dernierLu === null || $m->created_at?->gt($dernierLu)));
            if ($nonLu || $dernierLu === null) {
                app(MarquerConversationLue::class)->handle($conversation, $acteur);
                $this->dispatch('conversation-lue');
            }
        }

        return view('livewire.messagerie.fil', [
            'conversation' => $conversation, 'cas' => $cas, 'messages' => $messages, 'plusAnciens' => $plusAnciens,
            'titre' => $titre, 'participants' => $participants, 'acteur' => $acteur,
            'estAdmin' => $acteur->estAdmin(),
            'peutEcrire' => $acteur->can('chat.creer'),
            'lectureAutre' => $lectureDeLAutre,
            'version' => (int) $messages->max('id'),
            'max' => ContenuMessage::MAX,
            'afficherLienCas' => $this->conversationUlid !== null,
            'zone' => $acteur->estAdmin() ? 'admin' : 'pair',
        ]);
    }

    /** @return array{0: ?Conversation, 1: ?Cas} conversation et cas liés, relus sous le périmètre de l'utilisateur (404 sinon) */
    private function resoudre(): array
    {
        $acteur = $this->acteur();
        if ($this->conversationUlid !== null) {
            $conversation = Conversation::query()->lisiblesPar($acteur)->where('ulid', $this->conversationUlid)->firstOrFail();
            $cas = $conversation->type === TypeConversation::Cas ? Cas::query()->visiblePar($acteur)->find($conversation->cas_id) : null;

            return [$conversation, $cas];
        }
        $cas = Cas::query()->visiblePar($acteur)->where('ulid', (string) $this->casUlid)->firstOrFail();

        return [Conversation::query()->lisiblesPar($acteur)->where('cas_id', $cas->id)->first(), $cas];
    }

    private function basculerMasquage(int $messageId, bool $masquer, string $motif): void
    {
        $acteur = $this->acteur();
        [$conversation] = $this->resoudre();
        abort_if($conversation === null, 404);
        $message = Message::query()->where('conversation_id', $conversation->id)->findOrFail($messageId);
        try {
            if ($masquer) {
                app(MasquerMessage::class)->masquer($conversation, $message, $motif, $acteur);
                $this->dispatch('toast', type: 'success', message: 'Message masqué.');
            } else {
                app(MasquerMessage::class)->retablir($conversation, $message, $acteur);
                $this->dispatch('toast', type: 'success', message: 'Message rétabli.');
            }
        } catch (ActionChatRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}

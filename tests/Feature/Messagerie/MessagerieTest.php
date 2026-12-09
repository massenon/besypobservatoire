<?php

declare(strict_types=1);

use App\Actions\Chat\CreerConversationInterne;
use App\Actions\Chat\EnvoyerMessage;
use App\Actions\Chat\MasquerMessage;
use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypeConversation;
use App\Domain\Exceptions\ActionChatRefusee;
use App\Livewire\Messagerie\Archives;
use App\Livewire\Messagerie\Fil;
use App\Livewire\Messagerie\Index;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Victime;
use App\Notifications\NouveauMessage;
use App\Services\Messagerie\CompteursNavigation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->pair = pair();
    $this->autrePair = pair();
    $this->admin = admin();
    $this->autreAdmin = admin();
    $this->creer = app(CreerConversationInterne::class);
    $this->envoyer = app(EnvoyerMessage::class);
});

// ---------- Création et règles de destinataire (D-06 : jamais la victime) ----------

it('permet à un pair d\'écrire à un administrateur et à un administrateur d\'écrire à un pair', function () {
    $c = conversationEntre($this->pair, $this->admin);
    expect($c->type)->toBe(TypeConversation::Interne)->and($c->participants()->count())->toBe(2)->and($c->messages()->count())->toBe(1);
    $d = conversationEntre($this->admin, $this->pair, 'Retour');
    expect($d->participants()->pluck('users.id')->sort()->values()->all())->toBe(collect([$this->admin->id, $this->pair->id])->sort()->values()->all());
});

it('refuse pair à pair, soi-même, un compte inactif et un destinataire inconnu', function () {
    expect(fn () => conversationEntre($this->pair, $this->autrePair))->toThrow(ActionChatRefusee::class);
    expect(fn () => conversationEntre($this->admin, $this->admin))->toThrow(ActionChatRefusee::class);
    $suspendu = pair(['statut' => StatutUtilisateur::Suspendu]);
    expect(fn () => conversationEntre($this->admin, $suspendu))->toThrow(ActionChatRefusee::class);
    expect(Conversation::query()->count())->toBe(0);
});

it('exige un sujet et un premier message valides avant de créer quoi que ce soit', function () {
    expect(fn () => $this->creer->handle($this->pair, $this->admin, '  ', 'Texte'))->toThrow(ActionChatRefusee::class)
        ->and(fn () => $this->creer->handle($this->pair, $this->admin, str_repeat('s', 151), 'Texte'))->toThrow(ActionChatRefusee::class)
        ->and(fn () => $this->creer->handle($this->pair, $this->admin, 'Sujet', ''))->toThrow(ActionChatRefusee::class)
        ->and(fn () => $this->creer->handle($this->pair, $this->admin, 'Appeler 97 12 34 56', 'Texte'))->toThrow(ActionChatRefusee::class);
    expect(Conversation::query()->count())->toBe(0);
});

it('limite la création de conversations par heure', function () {
    foreach (range(1, 10) as $i) {
        conversationEntre($this->admin, $this->pair, 'Sujet '.$i);
    }
    expect(fn () => conversationEntre($this->admin, $this->pair, 'Onzième'))->toThrow(ActionChatRefusee::class);
});

// ---------- Périmètre : non-participant = 404 (super administrateur compris) ----------

it('donne 404 à un non-participant pour la page, le fil et les actions', function () {
    $c = conversationEntre($this->pair, $this->admin);
    actingAs($this->autrePair);
    get(route('messages.show', $c->ulid))->assertNotFound();
    Livewire::test(Fil::class, ['conversation' => $c->ulid])->assertNotFound();
    Livewire::test(Index::class)->assertDontSee('Point de suivi');

    actingAs($this->autreAdmin);
    get(route('messages.show', $c->ulid))->assertNotFound();
    Livewire::test(Index::class)->assertDontSee('Point de suivi');

    actingAs($this->pair);
    get(route('messages.show', $c->ulid))->assertOk()->assertSee('Point de suivi');
});

it('ne laisse pas le super administrateur lire une conversation dont il n\'est pas participant', function () {
    $super = utilisateur(RoleUtilisateur::SuperAdmin, [], true);
    $c = conversationEntre($this->pair, $this->admin);
    actingAs($super);
    get(route('messages.show', $c->ulid))->assertNotFound();
    expect(fn () => $this->envoyer->handle($c, $super, 'Je m\'invite'))->toThrow(HttpException::class);
    expect($c->messages()->count())->toBe(1);
});

it('verrouille les identifiants du fil : ulid forgé refusé', function () {
    $c = conversationEntre($this->pair, $this->admin);
    $autre = conversationEntre($this->autreAdmin, $this->autrePair);
    actingAs($this->pair);
    $t = Livewire::test(Fil::class, ['conversation' => $c->ulid]);
    expect(fn () => $t->set('conversationUlid', $autre->ulid))->toThrow(Exception::class);
    expect(fn () => $t->set('fenetre', 100000))->toThrow(Exception::class);
});

// ---------- Messages : chiffrés, texte brut, non supprimables ----------

it('chiffre le contenu des messages en base et garde le texte brut à l\'affichage', function () {
    $c = conversationEntre($this->pair, $this->admin);
    $this->envoyer->handle($c, $this->admin, '<b>Gras</b> & <script>alert(1)</script> https://exemple.invalid');
    $brut = DB::table('messages')->where('conversation_id', $c->id)->orderByDesc('id')->value('contenu');
    expect($brut)->not->toContain('Gras')->and($brut)->not->toContain('exemple.invalid');
    actingAs($this->pair);
    $html = Livewire::test(Fil::class, ['conversation' => $c->ulid])->html();
    expect($html)->toContain('&lt;b&gt;Gras&lt;/b&gt;')->and($html)->not->toContain('<script>alert')->and($html)->not->toContain('href="https://exemple.invalid"');
});

it('rend les messages non modifiables et non supprimables, même pour un administrateur', function () {
    $c = conversationEntre($this->pair, $this->admin);
    $m = $c->messages()->firstOrFail();
    expect(fn () => $m->forceFill(['contenu' => 'Réécrit'])->save())->toThrow(LogicException::class)
        ->and(fn () => $m->delete())->toThrow(LogicException::class);
    expect(Message::query()->whereKey($m->id)->first()?->contenu)->not->toBe('Réécrit');
});

it('refuse un message vide, trop long, avec une adresse e-mail ou un téléphone, mais accepte numéros de cas et dates', function () {
    $c = conversationEntre($this->pair, $this->admin);
    foreach (['', '   ', str_repeat('a', 2001), 'Écris à awa@exemple.invalid', 'Appelle le +229 97 12 34 56', 'Son numéro : 97123456'] as $texte) {
        expect(fn () => $this->envoyer->handle($c, $this->pair, $texte))->toThrow(ActionChatRefusee::class);
    }
    foreach (['Voir le cas CAS-2026-00012 du 2026-12-10', 'Rendez-vous le 12/12/2026 à 9 h'] as $texte) {
        expect($this->envoyer->handle($c, $this->pair, $texte))->toBeInstanceOf(Message::class);
    }
});

it('limite le débit d\'envoi', function () {
    $c = conversationEntre($this->pair, $this->admin);
    RateLimiter::clear('chat-envoi:'.$this->pair->id);
    foreach (range(1, 30) as $i) {
        $this->envoyer->handle($c, $this->pair, 'Message '.$i);
    }
    expect(fn () => $this->envoyer->handle($c, $this->pair, 'Trop'))->toThrow(ActionChatRefusee::class, 'trop vite');
});

it('n\'écrit jamais dans une archive importée', function () {
    $v = Victime::factory()->pourPair($this->pair)->create();
    $archive = Conversation::factory()->archive()->create(['victime_id' => $v->id]);
    expect(fn () => $this->envoyer->handle($archive, $this->admin, 'Bonjour'))->toThrow(ActionChatRefusee::class);
    expect($archive->messages()->count())->toBe(0);
});

// ---------- Lecture, accusés, compteurs ----------

it('met à jour l\'accusé de lecture à l\'ouverture du fil et affiche « Lu » à l\'expéditeur', function () {
    $c = conversationEntre($this->pair, $this->admin);
    expect(app(CompteursNavigation::class)->messagesNonLus($this->admin))->toBe(1);
    app(CompteursNavigation::class)->oublier();
    actingAs($this->admin);
    Livewire::test(Fil::class, ['conversation' => $c->ulid])->assertSee('Bonjour, pouvez-vous');
    app(CompteursNavigation::class)->oublier();
    expect(app(CompteursNavigation::class)->messagesNonLus($this->admin))->toBe(0)
        ->and($c->messages()->first()?->lu_le)->not->toBeNull();
    actingAs($this->pair);
    Livewire::test(Fil::class, ['conversation' => $c->ulid])->assertSee('Lu');
});

it('calcule les compteurs de la barre latérale en 2 requêtes au plus, sans N+1', function () {
    foreach (range(1, 6) as $i) {
        conversationEntre($this->pair, $this->admin, 'Sujet '.$i);
    }
    $compteurs = new CompteursNavigation;
    $this->admin->estAdmin();
    $this->admin->can('victimes.consulter_mineurs');
    DB::flushQueryLog();
    DB::enableQueryLog();
    $compteurs->messagesNonLus($this->admin);
    $compteurs->notificationsNonLues($this->admin);
    $compteurs->messagesNonLus($this->admin);
    $agregees = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '"messages"') || str_contains($q['query'], 'notifications'))->count();
    expect($agregees)->toBe(2)->and($compteurs->messagesNonLus($this->admin))->toBe(6);
});

it('liste les conversations sans N+1 et affiche les non lus', function () {
    foreach (range(1, 8) as $i) {
        conversationEntre($this->pair, $this->admin, 'Sujet '.$i);
    }
    actingAs($this->admin);
    DB::flushQueryLog();
    DB::enableQueryLog();
    Livewire::test(Index::class)->assertSee('Sujet 1')->assertSee('Sujet 8');
    $requetes = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'messages') || str_contains($q['query'], 'conversation'))->count();
    expect($requetes)->toBeLessThan(15);
});

it('filtre la liste par interlocuteur, sujet ou numéro de cas', function () {
    conversationEntre($this->admin, $this->pair, 'Budget trimestriel');
    $autre = pair(['prenom' => 'Zoulikha']);
    conversationEntre($this->admin, $autre, 'Autre sujet');
    actingAs($this->admin);
    Livewire::test(Index::class)->set('recherche', 'Zoulikha')->assertSee('Autre sujet')->assertDontSee('Budget trimestriel')
        ->set('recherche', 'budget')->assertSee('Budget trimestriel')->assertDontSee('Autre sujet');
});

// ---------- Notifications de messages : sans contenu, une par conversation ----------

it('prévient l\'autre participant sans texte ni auteur, une seule fois tant que la notification n\'est pas lue', function () {
    $c = conversationEntre($this->pair, $this->admin);
    $this->envoyer->handle($c, $this->pair, 'Deuxième message secret');
    $recues = $this->admin->notifications()->where('type', NouveauMessage::class)->get();
    expect($recues)->toHaveCount(1)->and($this->pair->notifications()->count())->toBe(0);
    $n = new NouveauMessage($c->ulid);
    $texte = json_encode($recues->first()?->data).$n->toMail($this->admin)->render();
    expect($texte)->not->toContain('secret')->and($texte)->not->toContain($this->pair->nom)->and($texte)->not->toContain('Bonjour, pouvez-vous');
});

it('envoie une nouvelle notification quand la précédente a été lue', function () {
    $c = conversationEntre($this->pair, $this->admin);
    expect($this->admin->unreadNotifications()->where('type', NouveauMessage::class)->count())->toBe(1);
    actingAs($this->admin);
    Livewire::test(Fil::class, ['conversation' => $c->ulid]);
    expect($this->admin->unreadNotifications()->where('type', NouveauMessage::class)->count())->toBe(0);
    $this->envoyer->handle($c, $this->pair, 'Encore un message');
    expect($this->admin->unreadNotifications()->where('type', NouveauMessage::class)->count())->toBe(1);
});

// ---------- Masquage ----------

it('permet à un administrateur de masquer et rétablir un message avec motif ; les autres ne voient jamais le contenu masqué', function () {
    $c = conversationEntre($this->pair, $this->admin);
    $this->envoyer->handle($c, $this->pair, 'Contenu délicat à masquer');
    $m = Message::query()->where('conversation_id', $c->id)->orderByDesc('id')->firstOrFail();

    actingAs($this->pair);
    Livewire::test(Fil::class, ['conversation' => $c->ulid])->call('masquerConfirme', $m->id, ['motif' => 'Tentative'])->assertSet('conversationUlid', $c->ulid);
    expect($m->fresh()?->masque)->toBeFalse();

    actingAs($this->admin);
    $t = Livewire::test(Fil::class, ['conversation' => $c->ulid]);
    $t->call('masquerConfirme', $m->id, ['motif' => ''])->assertDispatched('toast');
    expect($m->fresh()?->masque)->toBeFalse();
    $t->call('masquerConfirme', $m->id, ['motif' => 'Information personnelle'])->assertDispatched('toast');
    $m = $m->fresh();
    expect($m?->masque)->toBeTrue()->and($m?->masque_par_id)->toBe($this->admin->id)->and($m?->masque_motif)->toBe('Information personnelle');
    expect(DB::table('messages')->where('id', $m->id)->value('masque_motif'))->not->toContain('Information');
    $t->assertSee('Contenu délicat à masquer')->assertSee('Information personnelle');

    actingAs($this->pair);
    Livewire::test(Fil::class, ['conversation' => $c->ulid])->assertDontSee('Contenu délicat à masquer')->assertSee('Message masqué par un administrateur');

    actingAs($this->admin);
    Livewire::test(Fil::class, ['conversation' => $c->ulid])->call('retablirConfirme', $m->id);
    expect($m->fresh()?->masque)->toBeFalse()->and($m->fresh()?->masque_motif)->toBeNull();
    $journal = DB::table('activity_log')->whereIn('event', ['message.masque', 'message.retabli'])->get();
    expect($journal)->toHaveCount(2)->and($journal->pluck('properties')->implode(' '))->not->toContain('Contenu délicat')->not->toContain('Information personnelle');
});

it('refuse à un pair d\'utiliser l\'action de masquage hors interface', function () {
    $c = conversationEntre($this->pair, $this->admin);
    $m = $c->messages()->firstOrFail();
    expect(fn () => app(MasquerMessage::class)->masquer($c, $m, 'Motif', $this->pair))->toThrow(ActionChatRefusee::class);
});

// ---------- Archives importées ----------

it('ne montre jamais une archive dans la messagerie active et la réserve aux administrateurs en lecture seule', function () {
    $v = Victime::factory()->pourPair($this->pair)->create();
    $archive = Conversation::factory()->archive()->create(['victime_id' => $v->id]);
    $m = new Message;
    $m->forceFill(['conversation_id' => $archive->id, 'user_id' => null, 'de_victime' => true, 'contenu' => 'Ancien message archivé', 'created_at' => now()->subYear()])->save();

    actingAs($this->admin);
    Livewire::test(Index::class)->assertDontSee($v->code);
    get(route('messages.show', $archive->ulid))->assertNotFound();
    get(route('admin.messages.archives'))->assertOk()->assertSee($v->code);
    get(route('admin.messages.archives.show', $archive->ulid))->assertOk()->assertSee('Ancien message archivé')->assertSee('Personne accompagnée');
    expect(DB::table('activity_log')->where('event', 'archive.consultee')->count())->toBe(1);

    actingAs($this->pair);
    get(route('admin.messages.archives'))->assertForbidden();
    get(route('admin.messages.archives.show', $archive->ulid))->assertForbidden();
});

it('masque les archives de personnes mineures aux administrateurs non habilités', function () {
    $mineur = Victime::factory()->pourPair($this->pair)->create(['date_naissance' => now()->subYears(12)->format('Y-m-d')]);
    $archive = Conversation::factory()->archive()->create(['victime_id' => $mineur->id]);
    $this->admin->givePermissionTo([]);
    $this->admin->revokePermissionTo('victimes.consulter_mineurs');
    $this->admin->getAllPermissions();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    // les rôles donnent la permission : on la retire du rôle pour ce test
    Role::findByName('admin')->revokePermissionTo('victimes.consulter_mineurs');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    actingAs($this->admin->fresh());
    get(route('admin.messages.archives.show', $archive->ulid))->assertNotFound();
});

// ---------- Accessibilité et structure ----------

it('respecte la structure de page et l\'accessibilité statique de la messagerie', function () {
    $c = conversationEntre($this->pair, $this->admin);
    actingAs($this->admin);
    $html = get(route('messages.show', $c->ulid))->assertOk()->getContent();
    expect(substr_count($html, '<h1'))->toBe(1)->and($html)->not->toContain('style="')
        ->and($html)->toContain('role="log"')->and($html)->toContain('for="chat-texte"')->and($html)->toContain('aria-live="polite"');
    foreach ([route('messages.index'), route('notifications.index'), route('notifications.preferences')] as $url) {
        $page = get($url)->assertOk()->getContent();
        expect(substr_count($page, '<h1'))->toBe(1)->and($page)->not->toContain('style="');
    }
});

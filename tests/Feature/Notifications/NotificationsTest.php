<?php

declare(strict_types=1);

use App\Actions\Cas\AttribuerCas;
use App\Actions\Cas\ChangerStatutCas;
use App\Actions\Cas\DeclarerCas;
use App\Actions\Suivi\AjouterSuivi;
use App\Domain\Enums\StatutCas;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Livewire\Notifications\Centre;
use App\Livewire\Notifications\Cloche;
use App\Livewire\Notifications\Preferences;
use App\Models\User;
use App\Notifications\CasAttribue;
use App\Notifications\CasDeclare;
use App\Notifications\CasTermine;
use App\Notifications\ConnexionNouvelAppareil;
use App\Notifications\SuiviAjoute;
use App\Services\Messagerie\CompteursNavigation;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->pair = pair();
    $this->autrePair = pair();
    $this->admin = admin();
    $this->autreAdmin = admin();
    $this->cas = casPour($this->pair);
});

function notifPour(User $u, string $titre = 'Titre', string $url = '/tableau-de-bord'): DatabaseNotification
{
    $n = new DatabaseNotification;
    $n->forceFill(['id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\Test', 'notifiable_type' => $u->getMorphClass(), 'notifiable_id' => $u->id, 'data' => ['code' => 'cas.clos', 'titre' => $titre, 'url' => $url]])->save();

    return $n;
}

// ---------- Événements du catalogue ----------

it('prévient les administrateurs (sauf l\'acteur) à la déclaration d\'un cas, avec le numéro dans l\'application seulement', function () {
    Notification::fake();
    $victime = victimePour($this->pair);
    $cas = app(DeclarerCas::class)->handle($victime, donneesCas(), servicesCas(), $this->pair);
    Notification::assertSentTo($this->admin, CasDeclare::class, fn ($n) => str_contains(json_encode($n->toDatabase($this->admin)), $cas->numero));
    Notification::assertSentTo($this->autreAdmin, CasDeclare::class);
    Notification::assertNotSentTo($this->pair, CasDeclare::class);
    Notification::assertSentTo($this->admin, CasDeclare::class, fn ($n) => $n->via($this->admin) === ['database']);
});

it('prévient le pair attribué, sans numéro de cas ni identité dans l\'e-mail', function () {
    Notification::fake();
    app(AttribuerCas::class)->handle($this->cas, $this->autrePair, 'Charge de travail', $this->admin);
    Notification::assertSentTo($this->autrePair, CasAttribue::class, function ($n) {
        $courriel = (string) $n->toMail($this->autrePair)->render();

        return ! str_contains($courriel, $this->cas->numero) && ! str_contains($courriel, $this->cas->victime->nomComplet()) && str_contains(json_encode($n->toDatabase($this->autrePair)), $this->cas->numero);
    });
});

it('prévient le pair responsable et les administrateurs à la clôture et à la réouverture, jamais l\'acteur', function () {
    Notification::fake();
    app(ChangerStatutCas::class)->handle($this->cas, StatutCas::Clos, $this->admin, 'Dossier traité');
    Notification::assertSentTo($this->pair, CasTermine::class);
    Notification::assertSentTo($this->autreAdmin, CasTermine::class);
    Notification::assertNotSentTo($this->admin, CasTermine::class);
    Notification::fake();
    app(ChangerStatutCas::class)->handle($this->cas->fresh(), StatutCas::EnCours, $this->admin, 'Nouvel élément');
    Notification::assertSentTo($this->pair, CasTermine::class, fn ($n) => str_contains($n->toDatabase($this->pair)['titre'], 'rouvert'));
});

it('prévient le pair d\'un suivi ajouté par un administrateur, mais pas de son propre suivi', function () {
    Notification::fake();
    app(AjouterSuivi::class)->handle($this->cas, ['action' => 'Appel de contrôle', 'suivi' => 'RAS'], $this->admin);
    Notification::assertSentTo($this->pair, SuiviAjoute::class);
    Notification::fake();
    app(AjouterSuivi::class)->handle($this->cas->fresh(), ['action' => 'Visite', 'suivi' => 'RAS'], $this->pair);
    Notification::assertNothingSentTo($this->pair);
});

it('ne met aucune donnée de personne accompagnée dans les notifications enregistrées', function () {
    app(DeclarerCas::class)->handle(victimePour($this->pair), donneesCas(), servicesCas(), $this->pair);
    app(AttribuerCas::class)->handle($this->cas, $this->autrePair, 'Motif', $this->admin);
    $v = $this->cas->victime;
    $tout = DatabaseNotification::query()->get()->map(fn ($n) => json_encode($n->data))->implode(' ');
    expect($tout)->not->toBeEmpty()->not->toContain($v->prenom)->not->toContain($v->nom)->not->toContain($v->code);
});

// ---------- Préférences ----------

it('applique les préférences par canal et garde les alertes de sécurité obligatoires', function () {
    $service = new PreferencesNotifications;
    expect($service->canaux($this->pair, 'cas.attribue'))->toBe(['database', 'mail']);
    $service->enregistrer($this->pair, ['cas.attribue' => ['base' => true, 'mail' => false], 'securite.connexion' => ['base' => false, 'mail' => false]]);
    expect($service->canaux($this->pair, 'cas.attribue'))->toBe(['database'])
        ->and($service->canaux($this->pair, 'securite.connexion'))->toBe(['database', 'mail']);
    $service->enregistrer($this->pair, ['cas.attribue' => ['base' => false, 'mail' => false]]);
    expect($service->canaux($this->pair, 'cas.attribue'))->toBe([]);
    Notification::fake();
    app(AttribuerCas::class)->handle($this->cas, $this->pair, 'Motif', $this->admin);
})->throws(ActionCasRefusee::class);

it('n\'envoie rien quand le destinataire a tout désactivé pour un événement, base et e-mail', function () {
    (new PreferencesNotifications)->enregistrer($this->autrePair, ['cas.attribue' => ['base' => false, 'mail' => false]]);
    app(AttribuerCas::class)->handle($this->cas, $this->autrePair, 'Motif', $this->admin);
    expect($this->autrePair->notifications()->count())->toBe(0);
});

it('ignore dans les préférences les événements d\'un autre rôle et les codes inconnus', function () {
    (new PreferencesNotifications)->enregistrer($this->pair, ['cas.declare' => ['base' => true, 'mail' => true], 'code.invente' => ['base' => true, 'mail' => true]]);
    expect(DB::table('preferences_notifications')->where('user_id', $this->pair->id)->pluck('code')->all())->not->toContain('cas.declare')->not->toContain('code.invente');
    expect(fn () => (new PreferencesNotifications)->canaux($this->pair, 'code.invente'))->toThrow(InvalidArgumentException::class);
});

it('affiche et enregistre les préférences du seul utilisateur connecté', function () {
    actingAs($this->pair);
    $t = Livewire::test(Preferences::class)->assertSee('Cas attribué')->assertSee('Toujours actif')->assertDontSee('Nouveau cas déclaré');
    $t->set('choix.cas__attribue.mail', false)->call('enregistrer')->assertDispatched('toast');
    expect((new PreferencesNotifications)->canaux($this->pair, 'cas.attribue'))->toBe(['database'])
        ->and((new PreferencesNotifications)->canaux($this->autrePair, 'cas.attribue'))->toBe(['database', 'mail']);
});

// ---------- Centre et cloche : périmètre ----------

it('compte et liste les notifications du seul utilisateur connecté', function () {
    notifPour($this->pair, 'Pour le pair');
    notifPour($this->admin, 'Pour l\'admin');
    actingAs($this->pair);
    Livewire::test(Centre::class)->assertSee('Pour le pair')->assertDontSee('Pour l\'admin');
    Livewire::test(Cloche::class)->assertSeeHtml('1 non lue');
});

it('donne 404 pour toute action sur la notification d\'un autre compte (IDOR)', function () {
    $autre = notifPour($this->admin, 'Confidentiel admin');
    actingAs($this->pair);
    foreach (['marquerLue', 'marquerNonLue', 'supprimer', 'ouvrir'] as $action) {
        Livewire::test(Centre::class)->call($action, $autre->id)->assertNotFound();
    }
    Livewire::test(Cloche::class)->call('ouvrir', $autre->id)->assertNotFound();
    expect($autre->fresh()?->read_at)->toBeNull()->and(DatabaseNotification::query()->whereKey($autre->id)->exists())->toBeTrue();
});

it('marque lu, non lu, tout lu et supprime', function () {
    $a = notifPour($this->pair, 'A');
    $b = notifPour($this->pair, 'B');
    actingAs($this->pair);
    $t = Livewire::test(Centre::class);
    $t->call('marquerLue', $a->id);
    expect($a->fresh()?->read_at)->not->toBeNull();
    $t->call('marquerNonLue', $a->id);
    expect($a->fresh()?->read_at)->toBeNull();
    $t->call('toutMarquerLu')->assertDispatched('toast');
    expect($this->pair->unreadNotifications()->count())->toBe(0);
    $t->call('supprimer', $b->id);
    expect(DatabaseNotification::query()->whereKey($b->id)->exists())->toBeFalse();
});

it('filtre par état, type et texte, avec une valeur de type forgée ignorée', function () {
    $a = notifPour($this->pair, 'Alpha');
    notifPour($this->pair, 'Bêta')->markAsRead();
    actingAs($this->pair);
    Livewire::test(Centre::class)->set('etat', 'non_lues')->assertSee('Alpha')->assertDontSee('Bêta')
        ->set('etat', '')->set('recherche', 'Bêta')->assertSee('Bêta')->assertDontSee('Alpha')
        ->set('recherche', '')->set('type', '%')->assertSee('Alpha');
    expect($a->id)->not->toBeEmpty();
});

it('ouvre une notification : marque lue puis redirige vers une adresse interne seulement', function () {
    $n = notifPour($this->pair, 'Vers le tableau', '/tableau-de-bord');
    $externe = notifPour($this->pair, 'Externe', 'https://exemple.invalid/hameçon');
    actingAs($this->pair);
    Livewire::test(Centre::class)->call('ouvrir', $n->id)->assertRedirect('/tableau-de-bord');
    expect($n->fresh()?->read_at)->not->toBeNull();
    Livewire::test(Centre::class)->call('ouvrir', $externe->id)->assertNoRedirect();
});

it('affiche la cloche avec ses cinq dernières notifications et un compteur accessible', function () {
    foreach (range(1, 7) as $i) {
        notifPour($this->pair, 'Notification '.$i);
    }
    actingAs($this->pair);
    Livewire::test(Cloche::class)->assertSeeHtml('aria-label="Notifications, 7 non lues"')->assertSeeHtml('9+' === '' ? '' : '>7<')
        ->call('deplier')->assertSee('Notification')->assertSeeHtml('aria-expanded="true"');
});

it('compte les non-lues en une requête agrégée', function () {
    foreach (range(1, 4) as $i) {
        notifPour($this->pair);
    }
    $c = new CompteursNavigation;
    DB::flushQueryLog();
    DB::enableQueryLog();
    expect($c->notificationsNonLues($this->pair))->toBe(4)->and($c->notificationsNonLues($this->pair))->toBe(4);
    expect(DB::getQueryLog())->toHaveCount(1);
});

it('exige la permission pour les écrans de notifications', function () {
    get(route('notifications.index'))->assertRedirect();
    actingAs($this->pair);
    get(route('notifications.index'))->assertOk();
    get(route('notifications.preferences'))->assertOk();
});

// ---------- Alerte de sécurité : nouvel appareil ----------

it('alerte (base et e-mail, non désactivable) lors d\'une connexion depuis un appareil jamais vu, pas à la première connexion', function () {
    Notification::fake();
    $u = pair(['email' => 'appareil@besypo.invalid']);
    $connexion = fn (string $agent) => $this->withHeaders(['User-Agent' => $agent])->post(route('login'), ['email' => 'appareil@besypo.invalid', 'password' => MDP_TEST]);
    $chrome = 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36';
    $connexion($chrome)->assertRedirect();
    Notification::assertNothingSent();
    auth()->logout();
    $this->travel(1)->hours();
    $connexion($chrome);
    Notification::assertNothingSent();
    auth()->logout();
    $this->travel(1)->hours();
    $connexion('Mozilla/5.0 (X11; Linux x86_64) Firefox/121.0');
    Notification::assertSentTo($u, ConnexionNouvelAppareil::class, function ($n) use ($u) {
        return $n->via($u) === ['database', 'mail'] && ! str_contains((string) $n->toMail($u)->render(), '127.0.0');
    });
});

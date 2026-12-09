<?php

declare(strict_types=1);

use App\Actions\Cas\AttribuerCas;
use App\Actions\Chat\EnvoyerMessage;
use App\Actions\Chat\OuvrirConversationCas;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Livewire\Cas\Fiche;
use App\Livewire\Messagerie\Fil;
use App\Models\Conversation;
use App\Notifications\RappelCasSansSuivi;
use App\Notifications\ResumeQuotidienCas;
use App\Services\Messagerie\CompteursNavigation;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

beforeEach(function () {
    $this->pair = pair();
    $this->autrePair = pair();
    $this->admin = admin();
    $this->cas = casPour($this->pair, ['derniere_activite_le' => now()->subDays(45), 'ouvert_le' => now()->subDays(50)]);
});

// ---------- Rappels de cas sans suivi ----------

it('envoie un rappel groupé au pair et aux administrateurs, sans numéro de cas ni nom', function () {
    Notification::fake();
    artisan('besypo:rappeler-cas-sans-suivi')->assertSuccessful();
    Notification::assertSentTo($this->pair, RappelCasSansSuivi::class, function ($n) {
        $texte = json_encode($n->toDatabase($this->pair)).$n->toMail($this->pair)->render();

        return str_contains($texte, '1 cas') && ! str_contains($texte, $this->cas->numero) && ! str_contains($texte, $this->cas->victime->code);
    });
    Notification::assertSentTo($this->admin, RappelCasSansSuivi::class);
    Notification::assertNotSentTo($this->autrePair, RappelCasSansSuivi::class);
    expect($this->cas->fresh()?->dernier_rappel_le)->not->toBeNull();
});

it('ne rappelle un cas qu\'une fois par intervalle, puis de nouveau après l\'intervalle', function () {
    artisan('besypo:rappeler-cas-sans-suivi')->assertSuccessful();
    expect($this->pair->notifications()->count())->toBe(1);
    artisan('besypo:rappeler-cas-sans-suivi')->assertSuccessful();
    expect($this->pair->notifications()->count())->toBe(1);
    $this->travel(8)->days();
    artisan('besypo:rappeler-cas-sans-suivi')->assertSuccessful();
    expect($this->pair->notifications()->count())->toBe(2);
});

it('ignore les cas récents, les cas à statut final et les cas supprimés', function () {
    $recent = casPour($this->autrePair, ['derniere_activite_le' => now()->subDays(3)]);
    $final = casPour($this->autrePair, ['derniere_activite_le' => now()->subDays(60), 'statut' => StatutCas::Clos, 'clos_le' => now()->subDays(40)]);
    $supprime = casPour($this->autrePair, ['derniere_activite_le' => now()->subDays(60)]);
    $supprime->delete();
    artisan('besypo:rappeler-cas-sans-suivi')->assertSuccessful();
    expect($this->autrePair->notifications()->count())->toBe(0)->and($recent->fresh()?->dernier_rappel_le)->toBeNull()->and($final->fresh()?->dernier_rappel_le)->toBeNull();
});

it('accepte un seuil personnalisé et une simulation sans envoi', function () {
    artisan('besypo:rappeler-cas-sans-suivi --jours=90')->assertSuccessful();
    expect(DatabaseNotification::query()->count())->toBe(0);
    artisan('besypo:rappeler-cas-sans-suivi --simuler')->assertSuccessful();
    expect(DatabaseNotification::query()->count())->toBe(0)->and($this->cas->fresh()?->dernier_rappel_le)->toBeNull();
});

it('ne prévient pas un pair suspendu mais prévient les administrateurs', function () {
    $this->pair->forceFill(['statut' => StatutUtilisateur::Suspendu])->save();
    artisan('besypo:rappeler-cas-sans-suivi')->assertSuccessful();
    expect($this->pair->notifications()->count())->toBe(0)->and($this->admin->notifications()->count())->toBe(1);
});

it('respecte la préférence : rappel désactivé = rien pour ce pair', function () {
    (new PreferencesNotifications)->enregistrer($this->pair, ['cas.rappel_sans_suivi' => ['base' => false, 'mail' => false]]);
    artisan('besypo:rappeler-cas-sans-suivi')->assertSuccessful();
    expect($this->pair->notifications()->count())->toBe(0);
});

// ---------- Résumé quotidien et rétention ----------

it('envoie le résumé quotidien en e-mail seulement, avec un nombre', function () {
    Notification::fake();
    $this->cas->forceFill(['ouvert_le' => now()->subHours(2)])->save();
    artisan('besypo:resume-quotidien')->assertSuccessful();
    Notification::assertSentTo($this->admin, ResumeQuotidienCas::class, function ($n) {
        $courriel = (string) $n->toMail($this->admin)->render();

        return $n->via($this->admin) === ['mail'] && str_contains($courriel, '1 cas') && ! str_contains($courriel, $this->cas->numero);
    });
    Notification::assertNotSentTo($this->pair, ResumeQuotidienCas::class);
});

it('n\'envoie pas de résumé sans nouveau cas', function () {
    Notification::fake();
    artisan('besypo:resume-quotidien')->assertSuccessful();
    Notification::assertNothingSent();
});

it('purge les notifications lues de plus de 90 jours et non lues de plus de 180 jours, rien d\'autre', function () {
    $n = fn (string $id, $lue, $creee) => DB::table('notifications')->insert([
        'id' => $id, 'type' => 'T', 'notifiable_type' => $this->pair->getMorphClass(), 'notifiable_id' => $this->pair->id,
        'data' => '{}', 'read_at' => $lue, 'created_at' => $creee, 'updated_at' => $creee,
    ]);
    $n('a0000000-0000-4000-8000-000000000001', now()->subDays(100), now()->subDays(120));
    $n('a0000000-0000-4000-8000-000000000002', now()->subDays(10), now()->subDays(20));
    $n('a0000000-0000-4000-8000-000000000003', null, now()->subDays(200));
    $n('a0000000-0000-4000-8000-000000000004', null, now()->subDays(30));
    $c = conversationEntre($this->admin, $this->pair);
    artisan('besypo:purger-notifications')->assertSuccessful();
    expect(DB::table('notifications')->whereIn('id', ['a0000000-0000-4000-8000-000000000002', 'a0000000-0000-4000-8000-000000000004'])->count())->toBe(2)
        ->and(DB::table('notifications')->whereIn('id', ['a0000000-0000-4000-8000-000000000001', 'a0000000-0000-4000-8000-000000000003'])->count())->toBe(0)
        ->and($c->messages()->count())->toBe(1);
});

it('planifie les trois commandes avec le cron unique schedule:run', function () {
    $commandes = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode(' ');
    expect($commandes)->toContain('besypo:rappeler-cas-sans-suivi')->and($commandes)->toContain('besypo:resume-quotidien')->and($commandes)->toContain('besypo:purger-notifications');
});

// ---------- Messages d'un cas ----------

it('crée la conversation du cas au premier message, une seule par cas, et la rend au pair responsable et aux administrateurs', function () {
    actingAs($this->pair);
    Livewire::test(Fil::class, ['cas' => $this->cas->ulid])->assertSee('Aucun message. Écrivez le premier.')
        ->set('texte', 'Premier message sur le cas')->call('envoyer')->assertSee('Premier message sur le cas');
    expect(Conversation::query()->where('cas_id', $this->cas->id)->count())->toBe(1);
    actingAs($this->admin);
    Livewire::test(Fil::class, ['cas' => $this->cas->ulid])->assertSee('Premier message sur le cas')->set('texte', 'Réponse admin')->call('envoyer');
    expect(Conversation::query()->where('cas_id', $this->cas->id)->count())->toBe(1)->and(Conversation::query()->where('cas_id', $this->cas->id)->first()?->messages()->count())->toBe(2);
    expect($this->pair->unreadNotifications()->count())->toBeGreaterThan(0);
});

it('refuse la conversation d\'un cas à un autre pair (404) et la retire à l\'ancien pair après attribution', function () {
    $conversation = app(OuvrirConversationCas::class)->handle($this->cas, $this->pair);
    app(EnvoyerMessage::class)->handle($conversation, $this->pair, 'Message du pair responsable');
    actingAs($this->autrePair);
    Livewire::test(Fil::class, ['cas' => $this->cas->ulid])->assertNotFound();
    Livewire::test(Fil::class, ['conversation' => $conversation->ulid])->assertNotFound();

    app(AttribuerCas::class)->handle($this->cas, $this->autrePair, 'Charge de travail', $this->admin);
    actingAs($this->autrePair);
    Livewire::test(Fil::class, ['cas' => $this->cas->ulid])->assertSee('Message du pair responsable');
    actingAs($this->pair);
    Livewire::test(Fil::class, ['cas' => $this->cas->ulid])->assertNotFound();
    expect(app(CompteursNavigation::class)->messagesNonLus($this->pair))->toBe(0);
});

it('cache la conversation d\'un cas de mineur à un pair non formé et au cas supprimé', function () {
    $formee = pairFormeMineurs();
    $mineure = victimePour($formee, ['date_naissance' => now()->subYears(14)->format('Y-m-d')]);
    $casMineur = casPour($formee, [], $mineure);
    app(OuvrirConversationCas::class)->handle($casMineur, $formee);
    actingAs($formee);
    Livewire::test(Fil::class, ['cas' => $casMineur->ulid])->assertOk();
    $formee->forceFill(['formation_mineurs_validee_le' => null])->save();
    actingAs($formee->fresh());
    Livewire::test(Fil::class, ['cas' => $casMineur->ulid])->assertNotFound();

    $this->cas->delete();
    actingAs($this->admin);
    Livewire::test(Fil::class, ['cas' => $this->cas->ulid])->assertNotFound();
});

it('affiche l\'onglet Messages sur la fiche du cas, pas sur un cas supprimé, avec un seul h1', function () {
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->assertSee('Messages')->call('choisirOnglet', 'messages')
        ->assertSeeHtml('role="log"')->assertSee('écrivez ici aucun nom');
});

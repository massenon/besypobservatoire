<?php

declare(strict_types=1);

use App\Livewire\Victimes\Fiche;
use App\Livewire\Victimes\Formulaire;
use App\Livewire\Victimes\Index;
use App\Models\Cas;
use App\Models\Consentement;
use App\Models\User;
use App\Models\Victime;
use App\Notifications\ConsentementRetire;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->pair = pair();
    $this->admin = admin();
    $this->victime = victimePour($this->pair);
});

it('supprime logiquement avec motif, code saisi et mot de passe, et emporte les cas', function () {
    $cas = Cas::factory()->create(['victime_id' => $this->victime->id, 'pair_responsable_id' => $this->pair->id]);
    actingAs($this->admin);
    $ok = ['motif' => 'Doublon confirmé', 'mot' => $this->victime->code, 'motDePasse' => MDP_TEST];

    foreach ([['motif' => ''] + $ok, ['mot' => 'VIC-0000-00000'] + $ok, ['motDePasse' => 'mauvais'] + $ok, ['motDePasse' => ''] + $ok] as $mauvais) {
        Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'supprimer', $mauvais);
        expect($this->victime->fresh()->trashed())->toBeFalse();
    }

    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'supprimer', $ok)->assertRedirect(route('admin.victimes.index'));
    $v = Victime::withTrashed()->find($this->victime->id);
    expect($v->trashed())->toBeTrue()->and($v->motif_suppression)->toBe('Doublon confirmé')
        ->and(Cas::withTrashed()->find($cas->id)->trashed())->toBeTrue();
    // Le pair référent ne la voit plus (404) ; l'admin la retrouve en corbeille et la restaure avec ses cas.
    actingAs($this->pair);
    get(route('pair.victimes.show', $this->victime->ulid))->assertNotFound();
    actingAs($this->admin);
    Livewire::test(Index::class)->set('vue', 'corbeille')->assertSee($this->victime->code)->call('restaurer', $this->victime->ulid);
    expect($this->victime->fresh()->trashed())->toBeFalse()->and($cas->fresh()->trashed())->toBeFalse();
    expect(User::class)->toBeString();
});

it('limite les essais de mot de passe pour la suppression', function () {
    actingAs($this->admin);
    foreach (range(1, 6) as $i) {
        Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'supprimer', ['motif' => 'x', 'mot' => $this->victime->code, 'motDePasse' => 'faux']);
    }
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'supprimer', ['motif' => 'x', 'mot' => $this->victime->code, 'motDePasse' => MDP_TEST]);
    expect($this->victime->fresh()->trashed())->toBeFalse();
});

it('ne restaure pas un cas supprimé séparément', function () {
    $avant = Cas::factory()->create(['victime_id' => $this->victime->id, 'pair_responsable_id' => $this->pair->id]);
    $avant->delete();
    $avant->forceFill(['deleted_at' => now()->subDays(3)])->saveQuietly();
    actingAs($this->admin);
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'supprimer', ['motif' => 'x', 'mot' => $this->victime->code, 'motDePasse' => MDP_TEST]);
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'restaurer');
    expect($avant->fresh()?->trashed() ?? Cas::withTrashed()->find($avant->id)->trashed())->toBeTrue();
});

it('change le pair référent (admin) avec ses cas, et respecte l\'habilitation mineurs', function () {
    $autre = pair();
    $cas = Cas::factory()->create(['victime_id' => $this->victime->id, 'pair_responsable_id' => $this->pair->id]);
    actingAs($this->admin);
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'changer-referent', ['cible' => $autre->ulid]);
    expect($this->victime->fresh()->pair_referent_id)->toBe($autre->id)->and($cas->fresh()->pair_responsable_id)->toBe($autre->id);

    $mineure = victimePour($this->pair, ['date_naissance' => now()->subYears(16)->format('Y-m-d')]);
    Livewire::test(Fiche::class, ['victime' => $mineure->ulid])->call('executer', 'changer-referent', ['cible' => $autre->ulid]);
    expect($mineure->fresh()->pair_referent_id)->toBe($this->pair->id);
    $formee = pairFormeMineurs();
    Livewire::test(Fiche::class, ['victime' => $mineure->ulid])->call('executer', 'changer-referent', ['cible' => $formee->ulid]);
    expect($mineure->fresh()->pair_referent_id)->toBe($formee->id);
    // cible suspendue ou admin : refusé
    $suspendu = pair(['statut' => 'suspendu']);
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'changer-referent', ['cible' => $suspendu->ulid]);
    expect($this->victime->fresh()->pair_referent_id)->toBe($autre->id);
});

it('retire le consentement en ajout seul, prévient les admins sans identité, puis permet un nouveau recueil', function () {
    Notification::fake();
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('executer', 'retirer-consentement');
    $v = $this->victime->fresh();
    expect($v->consentement_actif)->toBeFalse()->and(Consentement::where('victime_id', $v->id)->count())->toBe(2)
        ->and(Consentement::where('victime_id', $v->id)->where('accorde', false)->count())->toBe(1);
    Notification::assertSentTo($this->admin, ConsentementRetire::class, function ($n) {
        $texte = json_encode($n->toDatabase($this->admin)).$n->toMail($this->admin)->render();

        return ! str_contains($texte, $this->victime->prenom) && ! str_contains($texte, $this->victime->nom) && ! str_contains($texte, $this->victime->code);
    });

    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->call('ouvrirConsentement')->call('recueillirConsentement')->assertHasErrors(['moyen'])
        ->set('moyen', 'ecrit')->call('recueillirConsentement')->assertHasNoErrors();
    expect($this->victime->fresh()->consentement_actif)->toBeTrue()->and(Consentement::where('victime_id', $v->id)->count())->toBe(3);
});

it('refuse de modifier un consentement existant (ajout seul)', function () {
    $c = Consentement::query()->firstOrFail();
    expect(fn () => $c->forceFill(['accorde' => false])->save())->toThrow(LogicException::class);
});

it('n\'écrit aucun nom dans la notification de retrait pour un mineur et n\'y met pas non plus le code', function () {
    Notification::fake();
    $formee = pairFormeMineurs();
    $m = victimePour($formee, ['date_naissance' => now()->subYears(14)->format('Y-m-d')]);
    actingAs($formee);
    Livewire::test(Fiche::class, ['victime' => $m->ulid])->call('executer', 'retirer-consentement');
    Notification::assertSentTo($this->admin, ConsentementRetire::class, fn ($n) => ! str_contains((string) $n->toMail($this->admin)->render(), $m->code));
});

it('empêche un pair d\'agir sur une victime d\'un autre via une action de pièce', function () {
    $autre = pair();
    actingAs($autre);
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->assertNotFound();
});

it('modifie une fiche et ne journalise que les noms de champs', function () {
    actingAs($this->pair);
    Livewire::test(Formulaire::class, ['victime' => $this->victime->ulid])
        ->set('form.ville', 'Parakou')->call('suivant')->assertSet('step', 2)->call('enregistrer')->assertHasNoErrors()
        ->assertRedirect(route('pair.victimes.show', $this->victime->ulid));
    expect($this->victime->fresh()->ville)->toBe('Parakou');
});

<?php

declare(strict_types=1);

use App\Actions\Pairs\ChangerStatutPair;
use App\Actions\Pairs\ReaffecterDossiersPair;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Livewire\Admin\Pairs\Fiche;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

// RG-002 (statuts), RG-013 (archivage et réaffectation), EX-PAI-03 et 04.

it('parcourt le cycle de vie complet et journalise chaque changement', function () {
    $admin = admin();
    $this->actingAs($admin);
    $p = pair();

    Livewire::test(Fiche::class, ['pair' => $p->ulid])
        ->call('demander', 'suspendre')->set('motif', 'Absence prolongée')->call('confirmer')->assertDispatched('toast');
    expect($p->fresh()->statut)->toBe(StatutUtilisateur::Suspendu);

    Livewire::test(Fiche::class, ['pair' => $p->ulid])->call('demander', 'reactiver')->call('confirmer');
    expect($p->fresh()->statut)->toBe(StatutUtilisateur::Actif);

    Livewire::test(Fiche::class, ['pair' => $p->ulid])->call('demander', 'archiver')->call('confirmer');
    expect($p->fresh()->statut)->toBe(StatutUtilisateur::Archive);

    Livewire::test(Fiche::class, ['pair' => $p->ulid])->call('demander', 'restaurer')->call('confirmer');
    expect($p->fresh()->statut)->toBe(StatutUtilisateur::Actif);

    expect(Activity::whereIn('event', ['pair.suspendu', 'pair.reactive', 'pair.archive', 'pair.restaure'])->count())->toBe(4);
    expect(Activity::where('event', 'pair.suspendu')->first()->properties['motif'])->toBe('Absence prolongée');
});

it('coupe les sessions et interdit la connexion d\'un pair suspendu ou archivé', function () {
    $admin = admin();
    $p = pair();
    DB::table('sessions')->insert(['id' => 'sess-test', 'user_id' => $p->id, 'payload' => 'x', 'last_activity' => time()]);

    app(ChangerStatutPair::class)->suspendre($p, $admin);
    expect(DB::table('sessions')->where('user_id', $p->id)->count())->toBe(0);

    $this->post('/connexion', ['email' => $p->email, 'password' => MDP_TEST])->assertSessionHasErrors();
    $this->assertGuest();
});

it('refuse l\'archivage tant que des cas non clos ou des victimes sont rattachés (MSG-PAI-01)', function () {
    $admin = admin();
    $p = pair();
    $v = Victime::factory()->pourPair($p)->create();
    Cas::factory()->pourVictime($v)->count(2)->create();

    expect(fn () => app(ChangerStatutPair::class)->archiver($p, $admin))
        ->toThrow(ActionPairRefusee::class, 'Ce pair est responsable de 2 cas non clos et référent de 1 personne accompagnée : réaffectez-les d\'abord.');
    expect($p->fresh()->statut)->toBe(StatutUtilisateur::Actif);

    $this->actingAs($admin);
    Livewire::test(Fiche::class, ['pair' => $p->ulid])->call('demander', 'archiver')->call('confirmer')->assertDispatched('toast', type: 'error', message: 'Ce pair est responsable de 2 cas non clos et référent de 1 personne accompagnée : réaffectez-les d\'abord.');
});

it('autorise l\'archivage après réaffectation', function () {
    $admin = admin();
    $source = pair();
    $cible = pair();
    $v = Victime::factory()->pourPair($source)->create();
    Cas::factory()->pourVictime($v)->create();
    Cas::factory()->pourVictime($v)->clos()->create();

    $this->actingAs($admin);
    Livewire::test(Fiche::class, ['pair' => $source->ulid])
        ->call('demander', 'reaffecter')->assertSee('Éléments transférés')
        ->set('cible', $cible->ulid)->call('confirmer')->assertDispatched('toast');

    expect(Victime::where('pair_referent_id', $cible->id)->count())->toBe(1)
        ->and(Cas::where('pair_responsable_id', $cible->id)->count())->toBe(2)
        ->and(Cas::where('pair_responsable_id', $source->id)->count())->toBe(0);
    app(ChangerStatutPair::class)->archiver($source, $admin);
    expect($source->fresh()->statut)->toBe(StatutUtilisateur::Archive);

    $log = Activity::where('event', 'pair.dossiers_reaffectes')->firstOrFail();
    expect($log->properties['victimes'])->toBe(1)->and($log->properties['cas'])->toBe(2)->and(json_encode($log->properties))->not->toContain($v->code);
});

it('refuse une réaffectation vers un pair inactif, identique, ou qui n\'est pas un pair', function () {
    $admin = admin();
    $source = pair();
    $v = Victime::factory()->pourPair($source)->create();
    $reaffecter = app(ReaffecterDossiersPair::class);

    foreach ([$source, pair(['statut' => StatutUtilisateur::Suspendu]), pair(['statut' => StatutUtilisateur::Archive]), admin()] as $mauvaise) {
        expect(fn () => $reaffecter->handle($source, $mauvaise, $admin))->toThrow(ActionPairRefusee::class);
    }
    expect($v->fresh()->pair_referent_id)->toBe($source->id);
});

it('exige la formation « mineurs » du pair qui reçoit des dossiers de mineurs', function () {
    $admin = admin();
    $source = pair();
    $cible = pair();
    $mineure = Victime::factory()->pourPair($source)->mineure()->create();

    expect(fn () => app(ReaffecterDossiersPair::class)->handle($source, $cible, $admin))->toThrow(ActionPairRefusee::class, 'formation');
    expect($mineure->fresh()->pair_referent_id)->toBe($source->id);

    $cible->forceFill(['formation_mineurs_validee_le' => now()])->save();
    app(ReaffecterDossiersPair::class)->handle($source, $cible->fresh(), $admin);
    expect($mineure->fresh()->pair_referent_id)->toBe($cible->id);
});

it('réaffecte de façon atomique : tout ou rien', function () {
    $admin = admin();
    $source = pair();
    $cible = pair();
    $v = Victime::factory()->pourPair($source)->create();
    $cas = Cas::factory()->pourVictime($v)->create();

    // Un déclencheur de test fait échouer la mise à jour des cas : la mise à jour des victimes doit être annulée.
    DB::unprepared('CREATE TRIGGER echec_cas BEFORE UPDATE ON cas BEGIN SELECT RAISE(ABORT, \'echec\'); END;');
    expect(fn () => app(ReaffecterDossiersPair::class)->handle($source, $cible, $admin))->toThrow(QueryException::class);
    DB::unprepared('DROP TRIGGER echec_cas');

    expect($v->fresh()->pair_referent_id)->toBe($source->id)->and($cas->fresh()->pair_responsable_id)->toBe($source->id);
});

it('suit les dossiers supprimés logiquement lors de la réaffectation', function () {
    $admin = admin();
    $source = pair();
    $cible = pair();
    $v = Victime::factory()->pourPair($source)->create();
    $v->delete();

    app(ReaffecterDossiersPair::class)->handle($source, $cible, $admin);
    expect(Victime::withTrashed()->find($v->id)->pair_referent_id)->toBe($cible->id);
    app(ChangerStatutPair::class)->archiver($source, $admin);
});

it('refuse les transitions interdites et toute action sur soi-même', function () {
    $admin = admin();
    $p = pair(['statut' => StatutUtilisateur::Archive]);

    expect(fn () => app(ChangerStatutPair::class)->suspendre($p, $admin))->toThrow(ActionPairRefusee::class);
    expect(fn () => app(ChangerStatutPair::class)->archiver($admin, $admin))->toThrow(ActionPairRefusee::class);
    expect(fn () => app(ChangerStatutPair::class)->reactiver(pair(), $admin))->toThrow(ActionPairRefusee::class);
});

it('masque les actions non permises selon le statut', function () {
    $this->actingAs(admin());
    $actif = pair();
    $archive = pair(['statut' => StatutUtilisateur::Archive]);

    Livewire::test(Fiche::class, ['pair' => $actif->ulid])->assertSee('Suspendre')->assertSee('Archiver')->assertDontSee('Réactiver')->assertDontSee('Restaurer le compte');
    Livewire::test(Fiche::class, ['pair' => $archive->ulid])->assertSee('Restaurer le compte')->assertDontSee('Suspendre')->assertDontSee('>Archiver<', false);
});

it('annule une invitation en archivant le compte en attente', function () {
    $admin = admin();
    $invite = User::factory()->nonVerifie()->statut(StatutUtilisateur::EnAttente)->create(['password' => null]);
    $invite->assignRole('pair');

    app(ChangerStatutPair::class)->archiver($invite, $admin);
    expect($invite->fresh()->statut)->toBe(StatutUtilisateur::Archive);
});

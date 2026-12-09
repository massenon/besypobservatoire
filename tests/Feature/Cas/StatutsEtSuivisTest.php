<?php

declare(strict_types=1);

use App\Actions\Cas\ChangerStatutCas;
use App\Actions\Cas\ModifierCas;
use App\Actions\Cas\RouvrirCas;
use App\Actions\Cas\SupprimerCas;
use App\Actions\Suivi\AjouterSuivi;
use App\Actions\Suivi\MasquerSuivi;
use App\Domain\Enums\StatutCas;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Livewire\Cas\Fiche;
use App\Models\Cas;
use App\Models\SuiviCas;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->pair = pair();
    $this->admin = admin();
    $this->cas = casPour($this->pair);
    $this->statuts = app(ChangerStatutCas::class);
    $this->suivis = app(AjouterSuivi::class);
});

it('applique la machine d\'états : transitions interdites refusées, clôture avec motif', function () {
    expect(fn () => $this->statuts->handle($this->cas, StatutCas::Transmis, $this->pair))->toThrow(ActionCasRefusee::class);
    expect(fn () => $this->statuts->handle($this->cas, StatutCas::Ouvert, $this->pair))->toThrow(ActionCasRefusee::class);
    $this->statuts->handle($this->cas, StatutCas::EnCours, $this->pair);
    expect($this->cas->fresh()->statut)->toBe(StatutCas::EnCours);
    $this->statuts->handle($this->cas, StatutCas::Transmis, $this->pair);
    expect(fn () => $this->statuts->handle($this->cas, StatutCas::Clos, $this->pair, '  '))->toThrow(ActionCasRefusee::class);
    $this->statuts->handle($this->cas, StatutCas::Clos, $this->pair, 'Situation résolue.');
    $c = $this->cas->fresh();
    expect($c->statut)->toBe(StatutCas::Clos)->and($c->clos_le)->not->toBeNull();
    expect(fn () => $this->statuts->handle($this->cas, StatutCas::EnCours, $this->pair, 'x'))->toThrow(ActionCasRefusee::class); // pair : pas de réouverture
});

it('réserve la réouverture aux administrateurs, avec motif, et efface la date de clôture', function () {
    $this->statuts->handle($this->cas, StatutCas::Clos, $this->pair, 'Terminé.');
    expect(fn () => app(RouvrirCas::class)->handle($this->cas, $this->pair, 'Nouveau fait'))->toThrow(ActionCasRefusee::class);
    expect(fn () => app(RouvrirCas::class)->handle($this->cas, $this->admin, ''))->toThrow(ActionCasRefusee::class);
    app(RouvrirCas::class)->handle($this->cas, $this->admin, 'Nouveau fait');
    $c = $this->cas->fresh();
    expect($c->statut)->toBe(StatutCas::EnCours)->and($c->clos_le)->toBeNull();
});

it('trace chaque transition au journal (de, vers, sans motif) et dans la chronologie', function () {
    $this->statuts->handle($this->cas, StatutCas::Clos, $this->pair, 'Motif confidentiel de test');
    $ligne = DB::table('activity_log')->where('event', 'cas.statut_change')->first();
    expect((string) $ligne->properties)->toContain('ouvert')->toContain('clos')->not->toContain('confidentiel');
    $s = SuiviCas::where('cas_id', $this->cas->id)->first();
    expect($s->statut_apres)->toBe(StatutCas::Clos)->and($s->suivi)->toContain('confidentiel');
});

it('refuse la clôture quand l\'âge de la personne n\'est pas précisé', function () {
    $this->cas->victime->forceFill(['tranche_age' => 'non_precise', 'date_naissance' => null])->save();
    expect(fn () => $this->statuts->handle($this->cas, StatutCas::Clos, $this->pair, 'x'))->toThrow(ActionCasRefusee::class);
});

it('ajoute un suivi en ajout seul, qui met à jour l\'activité', function () {
    $this->cas->forceFill(['derniere_activite_le' => now()->subDays(40)])->save();
    $s = $this->suivis->handle($this->cas, ['qualification' => 'Écoute', 'action' => 'Entretien.', 'suivi' => null], $this->pair);
    expect($s->auteur_id)->toBe($this->pair->id)->and($this->cas->fresh()->derniere_activite_le->isToday())->toBeTrue();
    expect(DB::table('suivis_cas')->where('id', $s->id)->value('action'))->not->toContain('Entretien');
    expect(fn () => $s->forceFill(['action' => 'modifié'])->save())->toThrow(LogicException::class);
    expect(fn () => $s->delete())->toThrow(LogicException::class);
});

it('refuse un suivi vide, trop long, daté du futur ou d\'avant les faits', function () {
    expect(fn () => $this->suivis->handle($this->cas, ['action' => '  ', 'suivi' => ''], $this->pair))->toThrow(ActionCasRefusee::class, 'Saisissez au moins l\'action menée ou le suivi.');
    expect(fn () => $this->suivis->handle($this->cas, ['action' => str_repeat('a', 2001)], $this->pair))->toThrow(ActionCasRefusee::class);
    expect(fn () => $this->suivis->handle($this->cas, ['action' => 'x', 'date_suivi' => now()->addDays(2)->format('Y-m-d\TH:i')], $this->pair))->toThrow(ActionCasRefusee::class);
    expect(fn () => $this->suivis->handle($this->cas, ['action' => 'x', 'date_suivi' => '1999-01-01T10:00'], $this->pair))->toThrow(ActionCasRefusee::class);
    expect(SuiviCas::count())->toBe(0);
});

it('change le statut avec un suivi, uniquement par une transition permise', function () {
    $s = $this->suivis->handle($this->cas, ['action' => 'Début de l\'accompagnement.', 'statut' => StatutCas::EnCours], $this->pair);
    expect($s->statut_apres)->toBe(StatutCas::EnCours)->and($this->cas->fresh()->statut)->toBe(StatutCas::EnCours)->and(SuiviCas::count())->toBe(1);
    expect(fn () => $this->suivis->handle($this->cas, ['action' => 'x', 'statut' => StatutCas::Ouvert], $this->pair))->toThrow(ActionCasRefusee::class);
    expect(SuiviCas::count())->toBe(1)->and($this->cas->fresh()->statut)->toBe(StatutCas::EnCours);
});

it('refuse tout suivi sur un cas clos, supprimé ou sans consentement', function () {
    $this->suivis->handle($this->cas, ['action' => 'ok'], $this->pair);
    $this->cas->victime->forceFill(['consentement_actif' => false])->save();
    expect(fn () => $this->suivis->handle($this->cas->fresh(), ['action' => 'x'], $this->pair))->toThrow(ActionCasRefusee::class);
    $this->cas->victime->forceFill(['consentement_actif' => true])->save();
    $this->statuts->handle($this->cas, StatutCas::Clos, $this->pair, 'fini');
    expect(fn () => $this->suivis->handle($this->cas->fresh(), ['action' => 'x'], $this->pair))->toThrow(ActionCasRefusee::class);
});

it('corrige par un suivi rectificatif qui garde l\'original', function () {
    $o = $this->suivis->handle($this->cas, ['action' => 'Erreur de saisie.'], $this->pair);
    $r = $this->suivis->handle($this->cas, ['action' => 'Correction.'], $this->pair, $o);
    expect($r->rectifie_suivi_id)->toBe($o->id)->and(SuiviCas::count())->toBe(2)->and($o->fresh()->action)->toBe('Erreur de saisie.');
    $autre = casPour($this->pair);
    $so = $this->suivis->handle($autre, ['action' => 'ailleurs'], $this->pair);
    expect(fn () => $this->suivis->handle($this->cas, ['action' => 'x'], $this->pair, $so))->toThrow(ActionCasRefusee::class);
});

it('n\'autorise le masquage qu\'à l\'administrateur, avec motif, sans détruire le suivi', function () {
    $s = $this->suivis->handle($this->cas, ['action' => 'Contenu.'], $this->pair);
    expect(fn () => app(MasquerSuivi::class)->masquer($s, 'motif', $this->pair))->toThrow(AuthorizationException::class);
    expect(fn () => app(MasquerSuivi::class)->masquer($s, ' ', $this->admin))->toThrow(ActionCasRefusee::class);
    app(MasquerSuivi::class)->masquer($s, 'Information inutile', $this->admin);
    expect($s->fresh()->masque)->toBeTrue()->and($s->fresh()->action)->toBe('Contenu.');
    app(MasquerSuivi::class)->retablir($s, $this->admin);
    expect($s->fresh()->masque)->toBeFalse();
});

it('cache un suivi masqué au pair dans la fiche', function () {
    $s = $this->suivis->handle($this->cas, ['action' => 'Texte sensible du suivi.'], $this->pair);
    app(MasquerSuivi::class)->masquer($s, 'Motif interne', $this->admin);
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid, 'onglet' => 'suivi'])->set('onglet', 'suivi')->assertDontSee('Texte sensible du suivi.')->assertSee('masqué par un administrateur');
    actingAs($this->admin);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->set('onglet', 'suivi')->assertSee('Texte sensible du suivi.')->assertSee('Motif interne');
});

it('modifie un cas non clos en journalisant les noms de champs seulement, et refuse un cas clos', function () {
    $modif = app(ModifierCas::class);
    $d = donneesCas(['lieu' => 'Porto-Novo', 'recit' => 'Nouveau récit confidentiel.']);
    $modif->handle($this->cas, $d, servicesCas(2), $this->pair);
    $c = $this->cas->fresh();
    expect($c->lieu)->toBe('Porto-Novo')->and($c->typesService()->count())->toBe(2);
    $ligne = DB::table('activity_log')->where('event', 'cas.modifie')->first();
    expect((string) $ligne->properties)->toContain('lieu')->toContain('services')->not->toContain('Porto-Novo')->not->toContain('confidentiel');
    $this->statuts->handle($this->cas, StatutCas::Clos, $this->pair, 'fini');
    expect(fn () => $modif->handle($this->cas->fresh(), $d, servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);
});

it('refuse à un pair de modifier un cas qui n\'est pas le sien', function () {
    $autre = casPour(pair());
    expect(fn () => app(ModifierCas::class)->handle($autre, donneesCas(), servicesCas(), $this->pair))->toThrow(AuthorizationException::class);
});

it('supprime logiquement (admin, motif) et restaure ; un pair ne peut pas supprimer', function () {
    $a = app(SupprimerCas::class);
    expect(fn () => $a->supprimer($this->cas, 'x', $this->pair))->toThrow(AuthorizationException::class);
    expect(fn () => $a->supprimer($this->cas, ' ', $this->admin))->toThrow(ActionCasRefusee::class);
    $a->supprimer($this->cas, 'Doublon', $this->admin);
    expect(Cas::count())->toBe(0)->and(Cas::withTrashed()->count())->toBe(1);
    $a->restaurer($this->cas, $this->admin);
    expect(Cas::count())->toBe(1)->and($this->cas->fresh()->motif_suppression)->toBeNull();
});

it('refuse de restaurer un cas dont la victime est dans la corbeille', function () {
    app(SupprimerCas::class)->supprimer($this->cas, 'x', $this->admin);
    $this->cas->victime->delete();
    expect(fn () => app(SupprimerCas::class)->restaurer($this->cas, $this->admin))->toThrow(ActionCasRefusee::class);
});

it('enchaîne les actions de la fiche : statut, suivi, récit journalisé', function () {
    actingAs($this->pair);
    $t = Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])
        ->call('executer', 'en_cours')->call('executer', 'clore', ['motif' => ''])->assertDispatched('toast');
    expect($this->cas->fresh()->statut)->toBe(StatutCas::EnCours);
    $t->assertSet('recitVisible', false)->assertDontSee('Récit synthétique')->call('afficherRecit')->assertSet('recitVisible', true)->assertSee('Récit synthétique');
    expect(DB::table('activity_log')->where('event', 'cas.recit_consulte')->count())->toBe(1);
    $t->set('suivi.actionMenee', 'Appel.')->call('enregistrerSuivi')->assertHasNoErrors();
    expect(SuiviCas::count())->toBe(2); // le changement de statut a aussi laissé sa trace
    $t->call('ouvrirSuivi')->call('enregistrerSuivi')->assertHasErrors(['suivi.actionMenee']);
});

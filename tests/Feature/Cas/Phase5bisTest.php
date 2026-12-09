<?php

declare(strict_types=1);

use App\Actions\Cas\AttribuerCas;
use App\Actions\Cas\ChangerStatutCas;
use App\Actions\Cas\DeclarerCas;
use App\Actions\Cas\GererPiecesCas;
use App\Actions\Cas\ModifierCas;
use App\Actions\Cas\RouvrirCas;
use App\Actions\Suivi\AjouterSuivi;
use App\Actions\Victimes\ChangerReferentVictime;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Domain\Exceptions\ReferentielUtilise;
use App\Livewire\Cas\Fiche;
use App\Livewire\Cas\Formulaire;
use App\Livewire\Cas\Index;
use App\Livewire\Victimes\Fiche as FicheVictime;
use App\Models\AttributionCas;
use App\Models\Cas;
use App\Models\DerogationConsentement;
use App\Models\MotifSansConsentement;
use App\Notifications\CasAttribue;
use App\Notifications\CasSansConsentement;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->pair = pair();
    $this->autre = pair();
    $this->admin = admin();
    $this->cas = casPour($this->pair);
    $this->statuts = app(ChangerStatutCas::class);
    $this->suivis = app(AjouterSuivi::class);
});

function derogationValide(): array
{
    referentielsDeBase();

    return ['motif_id' => MotifSansConsentement::query()->orderBy('id')->value('id'), 'commentaire' => 'Danger imminent signalé par téléphone.'];
}

// ---------- Statuts (D-44) ----------

it('parcourt les statuts intermédiaires de façon réversible, sans motif ni date de clôture', function () {
    $this->statuts->handle($this->cas, StatutCas::EnAttente, $this->pair);
    $this->statuts->handle($this->cas, StatutCas::EnCours, $this->pair);
    $this->statuts->handle($this->cas, StatutCas::Oriente, $this->pair);
    $this->statuts->handle($this->cas, StatutCas::EnAttente, $this->pair);
    $c = $this->cas->fresh();
    expect($c->statut)->toBe(StatutCas::EnAttente)->and($c->clos_le)->toBeNull();
    // ouvert -> transmis reste interdit
    expect(fn () => $this->statuts->handle(casPour($this->pair), StatutCas::Transmis, $this->pair))->toThrow(ActionCasRefusee::class);
});

it('exige un motif pour perdu de vue et abandonné, met le cas en lecture seule et ne le laisse rouvrir qu\'à un administrateur', function () {
    foreach ([StatutCas::PerduDeVue, StatutCas::Abandonne] as $final) {
        $cas = casPour($this->pair);
        expect(fn () => $this->statuts->handle($cas, $final, $this->pair, ' '))->toThrow(ActionCasRefusee::class);
        $this->statuts->handle($cas, $final, $this->pair, 'Plus de réponse après trois relances.');
        $c = $cas->fresh();
        expect($c->statut)->toBe($final)->and($c->clos_le)->not->toBeNull();
        expect(fn () => $this->suivis->handle($c, ['action' => 'x'], $this->pair))->toThrow(ActionCasRefusee::class);
        expect(fn () => app(ModifierCas::class)->handle($c, donneesCas(), servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);
        expect(fn () => app(ModifierCas::class)->handle($c, donneesCas(), servicesCas(), $this->admin))->toThrow(ActionCasRefusee::class);
        expect(fn () => app(GererPiecesCas::class)->ajouter($c, UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), $this->admin))->toThrow(ActionCasRefusee::class);
        expect(fn () => $this->statuts->handle($c, StatutCas::EnCours, $this->pair, 'Nouveau contact'))->toThrow(ActionCasRefusee::class);
        expect(fn () => app(RouvrirCas::class)->handle($c, $this->admin, ''))->toThrow(ActionCasRefusee::class);
        app(RouvrirCas::class)->handle($c, $this->admin, 'La personne a repris contact.');
        expect($c->fresh()->statut)->toBe(StatutCas::EnCours)->and($c->fresh()->clos_le)->toBeNull();
    }
});

it('n\'autorise aucune transition entre statuts finaux ni vers un autre statut que en cours à la réouverture', function () {
    $this->statuts->handle($this->cas, StatutCas::Clos, $this->pair, 'fini');
    foreach ([StatutCas::Abandonne, StatutCas::PerduDeVue, StatutCas::Oriente, StatutCas::Ouvert] as $vers) {
        expect(fn () => $this->statuts->handle($this->cas, $vers, $this->admin, 'x'))->toThrow(ActionCasRefusee::class);
    }
});

it('compte les huit statuts dans la liste et filtre par statut', function () {
    foreach (StatutCas::cases() as $s) {
        Cas::factory()->pourVictime(victimePour($this->pair))->avecStatut($s)->create([
            'categorie_id' => $this->cas->categorie_id, 'type_violence_id' => $this->cas->type_violence_id,
        ]);
    }
    actingAs($this->pair);
    $t = Livewire::test(Index::class);
    foreach (StatutCas::cases() as $s) {
        $t->assertSee($s->libellePluriel());
    }
    $t->set('statut', 'perdu_de_vue')->assertViewHas('cas', fn ($p) => $p->total() === 1 && $p->first()->statut === StatutCas::PerduDeVue);
    $t->set('statut', 'oriente')->assertViewHas('cas', fn ($p) => $p->total() === 1);
    $t->set('statut', 'inconnu')->assertSet('statut', '');
});

it('refuse à une base MySQL un statut hors liste (contrainte CHECK) quand le moteur le permet', function () {
    if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
        $this->markTestSkipped('Contrainte CHECK testée sur MySQL (scripts/e2e).');
    }
    expect(fn () => DB::table('cas')->where('id', $this->cas->id)->update(['statut' => 'invalide']))->toThrow(QueryException::class);
});

// ---------- Clôture d'un cas d'âge non précisé (D-34 amendé) ----------

it('permet à un administrateur, avec motif, de terminer un cas d\'âge non précisé, et pas à un pair', function () {
    $this->cas->victime->forceFill(['tranche_age' => 'non_precise', 'date_naissance' => null])->save();
    foreach ([StatutCas::Clos, StatutCas::PerduDeVue, StatutCas::Abandonne] as $final) {
        expect(fn () => $this->statuts->handle($this->cas->fresh(), $final, $this->pair, 'motif'))->toThrow(ActionCasRefusee::class, 'âge');
    }
    expect(fn () => $this->statuts->handle($this->cas->fresh(), StatutCas::Clos, $this->admin, ' '))->toThrow(ActionCasRefusee::class);
    $this->statuts->handle($this->cas->fresh(), StatutCas::Clos, $this->admin, 'Âge impossible à établir, situation réglée.');
    expect($this->cas->fresh()->statut)->toBe(StatutCas::Clos);
    $ligne = DB::table('activity_log')->where('event', 'cas.statut_change')->latest('id')->first();
    expect((string) $ligne->properties)->toContain('"age_non_precise":true')->not->toContain('impossible');
    // un pair ne voit pas les boutons de statut final tant que l'âge manque
    $autre = casPour($this->pair);
    $autre->victime->forceFill(['tranche_age' => 'non_precise', 'date_naissance' => null])->save();
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['cas' => $autre->ulid])->assertDontSee('Clore le cas')->assertDontSee('Marquer comme abandonné')->assertSee('Mettre en attente');
    actingAs($this->admin);
    Livewire::test(Fiche::class, ['cas' => $autre->ulid])->assertSee('Clore le cas')->assertSee('Marquer comme abandonné');
});

// ---------- Attribution (D-45) ----------

it('attribue un cas à un autre pair : visibilité transférée, historique en ajout seul, journal sans identité', function () {
    Notification::fake();
    $cas = $this->cas;
    $code = $cas->victime->code;
    $nom = $cas->victime->nomComplet();
    app(AttribuerCas::class)->handle($cas, $this->autre, 'Charge de travail du pair référent.', $this->admin);

    expect($cas->fresh()->pair_responsable_id)->toBe($this->autre->id);
    expect(Cas::query()->visiblePar($this->autre)->count())->toBe(1)->and(Cas::query()->visiblePar($this->pair)->count())->toBe(0);
    $h = AttributionCas::firstOrFail();
    expect($h->de_pair_id)->toBe($this->pair->id)->and($h->vers_pair_id)->toBe($this->autre->id)->and($h->attribue_par_id)->toBe($this->admin->id)
        ->and(DB::table('attributions_cas')->value('motif'))->not->toContain('Charge');
    expect(fn () => $h->forceFill(['motif' => 'x'])->save())->toThrow(LogicException::class);
    expect(fn () => $h->delete())->toThrow(LogicException::class);

    $ligne = DB::table('activity_log')->where('event', 'cas.attribue')->first();
    expect((string) $ligne->properties)->not->toContain($code)->not->toContain($nom)->not->toContain('Charge')->toContain($this->autre->ulid);
    Notification::assertSentTo($this->autre, CasAttribue::class, fn ($n) => ! str_contains(json_encode($n->toDatabase($this->autre)), $nom));
});

it('réserve l\'attribution aux administrateurs et refuse un pair, un inactif, le même pair ou un cas final', function () {
    $attribuer = app(AttribuerCas::class);
    expect(fn () => $attribuer->handle($this->cas, $this->autre, 'x', $this->pair))->toThrow(ActionCasRefusee::class);
    expect(fn () => $attribuer->handle($this->cas, $this->autre, ' ', $this->admin))->toThrow(ActionCasRefusee::class);
    expect(fn () => $attribuer->handle($this->cas, $this->pair, 'x', $this->admin))->toThrow(ActionCasRefusee::class);
    expect(fn () => $attribuer->handle($this->cas, $this->admin, 'x', $this->admin))->toThrow(ActionCasRefusee::class);
    $suspendu = pair(['statut' => StatutUtilisateur::Suspendu->value]);
    expect(fn () => $attribuer->handle($this->cas, $suspendu, 'x', $this->admin))->toThrow(ActionCasRefusee::class);
    $this->statuts->handle($this->cas, StatutCas::Abandonne, $this->pair, 'refus');
    expect(fn () => $attribuer->handle($this->cas->fresh(), $this->autre, 'x', $this->admin))->toThrow(ActionCasRefusee::class);
    expect(AttributionCas::count())->toBe(0);
});

it('exige la formation « mineurs » du pair attribué pour une personne mineure', function () {
    $formee = pairFormeMineurs();
    $mineure = victimePour($formee, ['date_naissance' => now()->subYears(15)->format('Y-m-d')]);
    $cas = casPour($formee, [], $mineure);
    expect(fn () => app(AttribuerCas::class)->handle($cas, $this->autre, 'x', $this->admin))->toThrow(ActionCasRefusee::class, 'mineurs');
    $autreFormee = pairFormeMineurs();
    app(AttribuerCas::class)->handle($cas, $autreFormee, 'Réorganisation', $this->admin);
    expect($cas->fresh()->pair_responsable_id)->toBe($autreFormee->id);
});

it('attribue un lot tout ou rien', function () {
    $c2 = casPour($this->pair);
    $mineure = victimePour($f = pairFormeMineurs(), ['date_naissance' => now()->subYears(15)->format('Y-m-d')]);
    $c3 = casPour($f, [], $mineure);
    expect(fn () => app(AttribuerCas::class)->lot([$this->cas, $c2, $c3], $this->autre, 'lot', $this->admin))->toThrow(ActionCasRefusee::class);
    expect(Cas::where('pair_responsable_id', $this->autre->id)->count())->toBe(0)->and(AttributionCas::count())->toBe(0);
    app(AttribuerCas::class)->lot([$this->cas, $c2], $this->autre, 'lot', $this->admin);
    expect(Cas::where('pair_responsable_id', $this->autre->id)->count())->toBe(2)->and(AttributionCas::count())->toBe(2);
});

it('donne au pair attribué la fiche du cas mais pas celle de la personne ni son identité, et garde les autres pairs dehors', function () {
    $victime = $this->cas->victime;
    $autreCas = casPour($this->pair, [], $victime);
    app(AttribuerCas::class)->handle($this->cas, $this->autre, 'Réorganisation', $this->admin);
    $tiers = pair();

    actingAs($this->autre);
    get(route('pair.cas.show', $this->cas->ulid))->assertOk();
    get(route('pair.cas.show', $autreCas->ulid))->assertNotFound(); // autre cas de la même personne
    get(route('pair.victimes.show', $victime->ulid))->assertNotFound();
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->set('onglet', 'victime')->assertDontSee($victime->nomComplet())->assertSee($victime->code)->assertSee('Identité réservée');
    Livewire::test(Index::class)->assertSee($this->cas->numero)->assertDontSee($autreCas->numero);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->assertDontSee('Attribuer à un autre pair');

    actingAs($this->pair); // l'ancien responsable n'a plus accès à ce cas, garde l'autre
    get(route('pair.cas.show', $this->cas->ulid))->assertNotFound();
    get(route('pair.cas.show', $autreCas->ulid))->assertOk();
    actingAs($tiers);
    get(route('pair.cas.show', $this->cas->ulid))->assertNotFound();
});

it('refuse l\'attribution par action Livewire à un pair (élévation de privilège) et la permet à l\'administrateur', function () {
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->call('executer', 'attribuer', ['pair' => $this->autre->ulid, 'motif' => 'x'])->assertForbidden();
    expect($this->cas->fresh()->pair_responsable_id)->toBe($this->pair->id);
    Livewire::test(Index::class)->set('selection', [$this->cas->ulid])->call('attribuerLot', ['pair' => $this->autre->ulid, 'motif' => 'x'])->assertForbidden();

    actingAs($this->admin);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->assertSee('Attribuer à un autre pair')
        ->call('executer', 'attribuer', ['pair' => $this->autre->ulid, 'motif' => 'Réorganisation'])->assertDispatched('toast', type: 'success');
    expect($this->cas->fresh()->pair_responsable_id)->toBe($this->autre->id);
    $c2 = casPour($this->pair);
    $c3 = casPour($this->pair);
    Livewire::test(Index::class)->set('selection', [$c2->ulid, $c3->ulid])->call('attribuerLot', ['pair' => $this->autre->ulid, 'motif' => 'Lot'])->assertDispatched('toast', type: 'success')->assertSet('selection', []);
    expect(Cas::where('pair_responsable_id', $this->autre->id)->count())->toBe(3);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->assertSee('Historique d\'attribution', false)->assertSee('Réorganisation');
});

it('laisse un cas attribué chez son pair quand le référent de la personne change', function () {
    $victime = $this->cas->victime;
    $c2 = casPour($this->pair, [], $victime);
    app(AttribuerCas::class)->handle($this->cas, $this->autre, 'x', $this->admin);
    $nouveau = pair();
    app(ChangerReferentVictime::class)->handle($victime, $nouveau, $this->admin);
    expect($this->cas->fresh()->pair_responsable_id)->toBe($this->autre->id)->and($c2->fresh()->pair_responsable_id)->toBe($nouveau->id);
});

it('ne lit que la victime de son périmètre : le pair attribué n\'ouvre pas la fiche de la personne (IDOR)', function () {
    app(AttribuerCas::class)->handle($this->cas, $this->autre, 'x', $this->admin);
    actingAs($this->autre);
    Livewire::test(FicheVictime::class, ['victime' => $this->cas->victime->ulid])->assertNotFound();
});

// ---------- Dérogation au consentement (D-46) ----------

it('refuse sans justification, accepte avec elle : déclaration sans consentement actif', function () {
    Notification::fake();
    $victime = $this->cas->victime;
    $victime->forceFill(['consentement_actif' => false])->save();
    $declarer = app(DeclarerCas::class);
    expect(fn () => $declarer->handle($victime, donneesCas(), servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class, 'justifiez');
    foreach ([['motif_id' => 999999, 'commentaire' => 'Danger imminent signalé.'], ['motif_id' => derogationValide()['motif_id'], 'commentaire' => 'court']] as $invalide) {
        expect(fn () => $declarer->handle($victime, donneesCas(), servicesCas(), $this->pair, $invalide))->toThrow(ActionCasRefusee::class);
    }
    expect(Cas::count())->toBe(1);

    $cas = $declarer->handle($victime, donneesCas(), servicesCas(), $this->pair, derogationValide());
    expect($cas->sans_consentement)->toBeTrue()->and(DerogationConsentement::count())->toBe(1);
    $d = DerogationConsentement::firstOrFail();
    expect($d->commentaire)->toContain('Danger imminent')->and(DB::table('derogations_consentement')->value('commentaire'))->not->toContain('Danger')
        ->and($d->suivi_id)->toBeNull()->and($d->auteur_id)->toBe($this->pair->id);
    expect(fn () => $d->forceFill(['commentaire' => 'x'])->save())->toThrow(LogicException::class);

    $ligne = DB::table('activity_log')->where('event', 'cas.derogation_consentement')->first();
    expect((string) $ligne->properties)->not->toContain('Danger')->not->toContain($victime->code)->not->toContain($victime->nomComplet());
    Notification::assertSentTo($this->admin, CasSansConsentement::class, function ($n) use ($victime) {
        $json = json_encode($n->toDatabase($this->admin)).$n->toMail($this->admin)->render();

        return ! str_contains($json, $victime->nomComplet()) && ! str_contains($json, $victime->code);
    });
    Notification::assertNotSentTo($this->pair, CasSansConsentement::class);
});

it('accepte un suivi sans consentement actif avec justification, l\'indique sur le suivi et le cas, et laisse changer le statut', function () {
    Notification::fake();
    $this->cas->victime->forceFill(['consentement_actif' => false])->save();
    expect(fn () => $this->suivis->handle($this->cas->fresh(), ['action' => 'x'], $this->pair))->toThrow(ActionCasRefusee::class);
    $s = $this->suivis->handle($this->cas->fresh(), ['action' => 'Appel d\'urgence.', 'derogation' => derogationValide()], $this->pair);
    expect($s->sans_consentement)->toBeTrue()->and($this->cas->fresh()->sans_consentement)->toBeTrue()
        ->and(DerogationConsentement::firstOrFail()->suivi_id)->toBe($s->id);
    Notification::assertSentTo($this->admin, CasSansConsentement::class);
    // un changement de statut reste possible sans consentement
    $this->statuts->handle($this->cas->fresh(), StatutCas::EnAttente, $this->pair);
    // motif inactif refusé
    $m = MotifSansConsentement::query()->firstOrFail();
    $m->forceFill(['actif' => false])->save();
    expect(fn () => $this->suivis->handle($this->cas->fresh(), ['action' => 'y', 'derogation' => ['motif_id' => $m->id, 'commentaire' => 'Commentaire suffisant.']], $this->pair))->toThrow(ActionCasRefusee::class);
});

it('n\'exige aucune justification quand le consentement est actif, et ne marque pas le cas', function () {
    $s = $this->suivis->handle($this->cas, ['action' => 'Suivi normal.', 'derogation' => derogationValide()], $this->pair);
    expect($s->sans_consentement)->toBeFalse()->and($this->cas->fresh()->sans_consentement)->toBeFalse()->and(DerogationConsentement::count())->toBe(0);
});

it('montre l\'indicateur dans la liste et la fiche, et les justifications aux administrateurs seulement', function () {
    $this->cas->victime->forceFill(['consentement_actif' => false])->save();
    $this->suivis->handle($this->cas->fresh(), ['action' => 'Suivi d\'urgence.', 'derogation' => derogationValide()], $this->pair);
    $autre = casPour($this->pair);

    actingAs($this->admin);
    Livewire::test(Index::class)->assertSee('Sans consentement actif')->set('consentement', 'sans')
        ->assertViewHas('cas', fn ($p) => $p->total() === 1 && $p->first()->id === $this->cas->id);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->assertSee('Sans consentement actif')->assertSee('Danger imminent signalé par téléphone.');
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['cas' => $this->cas->ulid])->assertSee('Sans consentement actif')->assertDontSee('Danger imminent signalé par téléphone.');
    Livewire::test(Fiche::class, ['cas' => $autre->ulid])->assertDontSee('Sans consentement actif');
});

it('déclare un cas sans consentement par le formulaire avec justification obligatoire', function () {
    referentielsDeBase();
    $victime = $this->cas->victime;
    $victime->forceFill(['consentement_actif' => false])->save();
    actingAs($this->pair);
    $t = Livewire::test(Formulaire::class)->call('choisirMode', 'existante')->set('victimeUlid', $victime->ulid)
        ->assertSee('Justification : pas de consentement actif')->call('suivant')->assertHasErrors(['derogMotif', 'derogCommentaire'])
        ->set('derogMotif', (string) derogationValide()['motif_id'])->set('derogCommentaire', 'Danger imminent signalé par téléphone.')->call('suivant')->assertHasNoErrors()->assertSet('step', 2);
    expect($t->get('step'))->toBe(2);
});

it('administre les motifs dans les référentiels, sans les supprimer une fois utilisés', function () {
    referentielsDeBase();
    actingAs($this->admin);
    $m = MotifSansConsentement::query()->firstOrFail();
    Livewire::test(App\Livewire\Admin\Referentiels\Index::class)->call('choisirType', 'motifs')->assertSee($m->libelle);
    $this->cas->victime->forceFill(['consentement_actif' => false])->save();
    app(DeclarerCas::class)->handle($this->cas->victime, donneesCas(), servicesCas(), $this->pair, ['motif_id' => $m->id, 'commentaire' => 'Danger imminent signalé.']);
    expect($m->estUtilise())->toBeTrue();
    expect(fn () => $m->delete())->toThrow(ReferentielUtilise::class);
});

// ---------- Pièces jointes (D-37 confirmé) ----------

it('ne laisse retirer une pièce qu\'à l\'administrateur ou à son auteur', function () {
    Storage::fake('local');
    $gerer = app(GererPiecesCas::class);
    $piece = $gerer->ajouter($this->cas, UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"), $this->pair);
    app(AttribuerCas::class)->handle($this->cas, $this->autre, 'x', $this->admin);
    expect(fn () => $gerer->retirer($piece->fresh(), $this->autre))->toThrow(ActionCasRefusee::class);
    $gerer->retirer($piece->fresh(), $this->admin);
    expect($this->cas->piecesJointes()->count())->toBe(0);
});

<?php

declare(strict_types=1);

use App\Actions\Cas\EnregistrerSignalement;
use App\Domain\Enums\StatutCas;
use App\Livewire\Cas\Fiche;
use App\Livewire\Cas\Formulaire;
use App\Livewire\Cas\Index;
use App\Livewire\Victimes\Fiche as FicheVictime;
use App\Livewire\Victimes\Formulaire as FormulaireVictime;
use App\Models\Cas;
use App\Models\PieceJointe;
use App\Models\Victime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->pair = pair();
    $this->admin = admin();
});

it('liste sans N+1 : le nombre de requêtes ne dépend pas du nombre de cas', function () {
    casPour($this->pair);
    actingAs($this->pair);
    $compter = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(Index::class)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $compter();
    $peu = $compter();
    for ($i = 0; $i < 12; $i++) {
        casPour($this->pair);
    }
    $beaucoup = $compter();
    expect($beaucoup)->toBeLessThanOrEqual($peu + 2);
});

it('filtre par onglet de statut, catégorie, période et « sans suivi depuis »', function () {
    $ouvert = casPour($this->pair);
    $encours = casPour($this->pair, ['statut' => StatutCas::EnCours]);
    $vieux = casPour($this->pair, ['derniere_activite_le' => now()->subDays(50)]);
    actingAs($this->pair);
    Livewire::test(Index::class)->call('choisirOnglet', 'en_cours')->assertSee($encours->numero)->assertDontSee($ouvert->numero);
    Livewire::test(Index::class)->set('sansSuivi', '30')->assertSee($vieux->numero)->assertDontSee($ouvert->numero);
    Livewire::test(Index::class)->set('du', now()->addDay()->format('Y-m-d'))->assertDontSee($ouvert->numero);
    Livewire::test(Index::class)->set('du', 'pas-une-date')->assertSet('du', '')->assertSee($ouvert->numero);
    Livewire::test(Index::class)->set('statut', 'corbeille')->assertSet('statut', ''); // corbeille réservée à l'admin
    Livewire::test(Index::class)->set('recherche', substr($ouvert->numero, 0, 14))->assertSee($ouvert->numero);
});

it('affiche les états vide et sans résultat, sans jamais montrer de récit', function () {
    actingAs($this->pair);
    Livewire::test(Index::class)->assertSee('Aucun cas déclaré');
    $cas = casPour($this->pair);
    Livewire::test(Index::class)->assertDontSee('Récit synthétique')->set('recherche', 'introuvable')->assertSee('Aucun résultat');
    expect($cas->exists)->toBeTrue();
});

it('trie uniquement sur les colonnes autorisées', function () {
    casPour($this->pair);
    actingAs($this->pair);
    Livewire::test(Index::class)->set('tri', 'recit')->assertSet('tri', 'derniere_activite_le')->call('trier', 'recit')->assertSet('tri', 'derniere_activite_le');
});

it('téléverse, télécharge et retire une pièce de cas (ajout par soi, pas de photo)', function () {
    Storage::fake('local');
    $cas = casPour($this->pair);
    actingAs($this->pair);
    $fichier = UploadedFile::fake()->createWithContent('preuve.pdf', '%PDF-1.4
1 0 obj<<>>endobj
trailer<<>>
%%EOF');
    Livewire::test(Fiche::class, ['cas' => $cas->ulid])->set('onglet', 'pieces')->set('fichier', $fichier)->call('ajouterPiece')->assertHasNoErrors();
    $piece = PieceJointe::firstOrFail();
    expect($piece->attachable_type)->toBe('cas')->and($piece->type->value)->toBe('document')->and($piece->ajoute_par_id)->toBe($this->pair->id);
    get(route('pieces.telecharger', $piece->ulid))->assertOk();
    Livewire::test(Fiche::class, ['cas' => $cas->ulid])->call('retirerPieceConfirmee', $piece->ulid);
    expect(PieceJointe::count())->toBe(0);
});

it('refuse un fichier piégé sur un cas', function () {
    Storage::fake('local');
    $cas = casPour($this->pair);
    actingAs($this->pair);
    $faux = UploadedFile::fake()->createWithContent('photo.php.jpg', '<?php echo 1;');
    Livewire::test(Fiche::class, ['cas' => $cas->ulid])->set('fichier', $faux)->call('ajouterPiece')->assertHasErrors('fichier');
    expect(PieceJointe::count())->toBe(0);
});

it('enregistre un signalement chiffré, réservé à l\'administrateur', function () {
    $cas = casPour($this->pair);
    expect(fn () => app(EnregistrerSignalement::class)->handle($cas, ['date' => now()->format('Y-m-d'), 'autorite' => 'Brigade des mineurs'], $this->pair))->toThrow(AuthorizationException::class);
    app(EnregistrerSignalement::class)->handle($cas, ['date' => now()->format('Y-m-d'), 'autorite' => 'Brigade des mineurs', 'reference' => 'REF-1'], $this->admin);
    expect($cas->fresh()->signalement['autorite'])->toBe('Brigade des mineurs')
        ->and(DB::table('cas')->where('id', $cas->id)->value('signalement'))->not->toContain('Brigade');
    actingAs($this->admin);
    Livewire::test(Fiche::class, ['cas' => $cas->ulid])->assertSee('Brigade des mineurs');
});

it('porte l\'indicateur de danger imminent et les mesures de protection chiffrées', function () {
    $cas = casPour($this->pair, ['danger_imminent' => true, 'mesures_protection' => 'Hébergement chez un proche.']);
    expect(DB::table('cas')->where('id', $cas->id)->value('mesures_protection'))->not->toContain('Hébergement');
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['cas' => $cas->ulid])->assertSee('Danger imminent')->assertDontSee('Hébergement chez un proche.')
        ->call('afficherRecit')->assertSee('Hébergement chez un proche.');
});

it('journalise l\'historique mais cache les accès au pair', function () {
    $cas = casPour($this->pair);
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['cas' => $cas->ulid])->set('onglet', 'historique')->assertDontSee('Fiche consultée');
    actingAs($this->admin);
    Livewire::test(Fiche::class, ['cas' => $cas->ulid])->set('onglet', 'historique')->assertSee('Fiche consultée');
});

it('propose « Déclarer un cas » sur la fiche victime seulement avec un consentement actif, et lie les cas', function () {
    $victime = victimePour($this->pair);
    $cas = casPour($this->pair, [], $victime);
    actingAs($this->pair);
    Livewire::test(FicheVictime::class, ['victime' => $victime->ulid])->set('onglet', 'cas')
        ->assertSee('Déclarer un cas')->assertSee(route('pair.cas.show', $cas->ulid), false);
    $victime->forceFill(['consentement_actif' => false])->save();
    Livewire::test(FicheVictime::class, ['victime' => $victime->ulid])->set('onglet', 'cas')->assertDontSee('Déclarer un cas');
});

it('enregistre le contexte de protection d\'un mineur (chiffré) et jamais pour un adulte', function () {
    textesConsentement();
    $formee = pairFormeMineurs();
    actingAs($formee);
    $form = fn (string $naissance) => Livewire::test(FormulaireVictime::class)
        ->set('form.prenom', 'Test')->set('form.nom', 'Synthetique')->set('form.dateNaissance', $naissance)
        ->set('form.ctxScolarisation', 'Collège')->set('form.repNom', 'Tuteur Test')->set('form.repLien', 'Tuteur')
        ->call('suivant')->call('suivant')->set('consent', true)->set('moyen', 'oral')->call('suivant')->call('suivant')->call('enregistrer');
    $form(now()->subYears(16)->format('Y-m-d'));
    $mineur = Victime::latest('id')->firstOrFail();
    expect($mineur->contexte_protection['scolarisation'] ?? null)->toBe('Collège')
        ->and(DB::table('victimes')->where('id', $mineur->id)->value('contexte_protection'))->not->toContain('Collège');
    $form('1990-01-01');
    expect(Victime::latest('id')->firstOrFail()->contexte_protection)->toBeNull();
});

it('structure chaque page de cas : un h1 et le fil d\'Ariane', function () {
    $cas = casPour($this->pair);
    actingAs($this->pair);
    foreach ([route('pair.cas.index'), route('pair.cas.show', $cas->ulid), route('pair.cas.modifier', $cas->ulid), route('pair.cas.creer')] as $url) {
        $html = get($url)->assertOk()->getContent();
        expect(substr_count($html, '<h1'))->toBe(1)->and($html)->toContain('breadcrumb');
    }
    expect(Cas::count())->toBe(1);
});

it('refuse l\'ouverture du formulaire de modification d\'un cas clos', function () {
    $cas = casPour($this->pair, ['statut' => StatutCas::Clos, 'clos_le' => now()]);
    actingAs($this->pair);
    get(route('pair.cas.modifier', $cas->ulid))->assertForbidden();
});

it('modifie un cas par l\'assistant en 3 étapes et revient à la fiche', function () {
    $cas = casPour($this->pair);
    actingAs($this->pair);
    Livewire::test(Formulaire::class, ['cas' => $cas->ulid])
        ->assertSet('form.recit', $cas->recit)->set('form.lieu', 'Parakou')
        ->call('suivant')->assertSet('step', 2)->call('suivant')->assertSet('step', 3)
        ->call('enregistrer')->assertHasNoErrors()->assertRedirect(route('pair.cas.show', $cas->ulid));
    expect($cas->fresh()->lieu)->toBe('Parakou');
    expect(DB::table('activity_log')->where('event', 'cas.recit_consulte')->count())->toBe(1);
});

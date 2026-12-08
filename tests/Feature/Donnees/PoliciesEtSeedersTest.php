<?php

declare(strict_types=1);

use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\TypeTexteConsentement;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\Conversation;
use App\Models\DemandeDroit;
use App\Models\ImportRun;
use App\Models\Parametre;
use App\Models\PieceJointe;
use App\Models\SuiviCas;
use App\Models\TexteConsentement;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ParametresSeeder;
use Database\Seeders\ReferentielsSeeder;
use Database\Seeders\TexteConsentementSeeder;
use Illuminate\Support\Facades\DB;

// Policies de base (portée par objet) et seeders de référence.

function superAdmin(): User
{
    return utilisateur(RoleUtilisateur::SuperAdmin, [], true);
}

it('limite un pair à ses victimes et à ses cas, un admin voit tout', function () {
    $moi = pair();
    $autre = pair();
    $admin = admin();
    $maVictime = Victime::factory()->pourPair($moi)->create();
    $sienne = Victime::factory()->pourPair($autre)->create();
    $monCas = Cas::factory()->pourVictime($maVictime)->create();
    $sonCas = Cas::factory()->pourVictime($sienne)->create();

    expect($moi->can('view', $maVictime))->toBeTrue()->and($moi->can('update', $maVictime))->toBeTrue()
        ->and($moi->can('view', $sienne))->toBeFalse()->and($moi->can('update', $sienne))->toBeFalse()
        ->and($moi->can('delete', $maVictime))->toBeFalse()
        ->and($moi->can('view', $monCas))->toBeTrue()->and($moi->can('view', $sonCas))->toBeFalse()
        ->and($admin->can('view', $sienne))->toBeTrue()->and($admin->can('delete', $sienne))->toBeTrue()
        ->and($admin->can('view', $sonCas))->toBeTrue();

    expect(Victime::query()->visiblePar($moi)->pluck('id')->all())->toBe([$maVictime->id])
        ->and(Cas::query()->visiblePar($moi)->pluck('id')->all())->toBe([$monCas->id])
        ->and(Victime::query()->visiblePar($admin)->count())->toBe(2)
        ->and(Cas::query()->visiblePar($admin)->count())->toBe(2);
});

it('refuse à tout anonyme l\'accès aux dossiers', function () {
    $victime = Victime::factory()->create();

    expect(Gate::forUser(null)->allows('view', $victime))->toBeFalse();
});

it('réserve les dossiers de mineurs aux admins habilités et aux pairs formés', function () {
    $pair = pair();
    $admin = admin();
    $mineure = Victime::factory()->mineure()->pourPair($pair)->create();
    $cas = Cas::factory()->pourVictime($mineure)->create();

    expect($pair->can('view', $mineure))->toBeFalse()->and($pair->can('view', $cas))->toBeFalse()
        ->and(Victime::query()->visiblePar($pair)->count())->toBe(0)->and(Cas::query()->visiblePar($pair)->count())->toBe(0)
        ->and($admin->can('view', $mineure))->toBeTrue(); // permission victimes.consulter_mineurs

    $pair->forceFill(['formation_mineurs_validee_le' => now()])->save();
    $pair = $pair->fresh();
    expect($pair->can('view', $mineure))->toBeTrue()->and($pair->can('view', $cas))->toBeTrue()
        ->and(Victime::query()->visiblePar($pair)->count())->toBe(1)
        ->and($pair->can('viewDonneesSensibles', $mineure))->toBeFalse();
});

it('interdit toute modification ou suppression de suivi à un admin, et la création hors de son périmètre à un pair', function () {
    $moi = pair();
    $admin = admin();
    $suivi = SuiviCas::factory()->create();
    $mien = SuiviCas::factory()->create(['cas_id' => Cas::factory()->pourVictime(Victime::factory()->pourPair($moi)->create())->create()->id]);

    expect($admin->can('update', $suivi))->toBeFalse()->and($admin->can('delete', $suivi))->toBeFalse()
        ->and($moi->can('update', $mien))->toBeFalse()->and($moi->can('delete', $mien))->toBeFalse()
        ->and($moi->can('create', $mien))->toBeTrue()->and($moi->can('create', $suivi))->toBeFalse()
        ->and($moi->can('view', $mien))->toBeTrue()->and($moi->can('view', $suivi))->toBeFalse();
});

it('autorise les référentiels en lecture aux pairs et en gestion aux admins, jamais la suppression d\'un élément utilisé', function () {
    $pair = pair();
    $admin = admin();
    $utilise = Cas::factory()->create()->categorie;
    $libre = TypeService::factory()->create();

    expect($pair->can('viewAny', CategorieCas::class))->toBeTrue()->and($pair->can('create', CategorieCas::class))->toBeFalse()
        ->and($pair->can('update', $libre))->toBeFalse()
        ->and($admin->can('create', TypeViolence::class))->toBeTrue()->and($admin->can('update', $utilise))->toBeTrue()
        ->and($admin->can('delete', $utilise))->toBeFalse()->and($admin->can('delete', $libre))->toBeTrue();
});

it('lit une conversation active si l\'on y participe, et l\'archive importée uniquement en tant qu\'admin, sans y écrire', function () {
    $pair = pair();
    $hors = pair();
    $admin = admin();
    $active = Conversation::factory()->create();
    $active->participants()->attach([$pair->id, $admin->id]);
    $archive = Conversation::factory()->archive()->create();
    $archive->participants()->attach($pair->id);

    expect($pair->can('view', $active->load('participants')))->toBeTrue()->and($pair->can('envoyer', $active))->toBeTrue()
        ->and($hors->can('view', $active))->toBeFalse()->and($hors->can('envoyer', $active))->toBeFalse()
        ->and($pair->can('view', $archive->load('participants')))->toBeFalse()
        ->and($admin->can('view', $archive))->toBeTrue()
        ->and($admin->can('envoyer', $archive))->toBeFalse();
});

it('suit l\'autorisation de l\'objet pour les pièces jointes', function () {
    $moi = pair();
    $autre = pair();
    $victime = Victime::factory()->pourPair($moi)->create();
    $piece = PieceJointe::factory()->create(['attachable_type' => 'victime', 'attachable_id' => $victime->id]);

    expect($moi->can('view', $piece))->toBeTrue()->and($autre->can('view', $piece))->toBeFalse()
        ->and($moi->can('delete', $piece))->toBeTrue()->and($autre->can('delete', $piece))->toBeFalse();
});

it('réserve droits des personnes et rapports d\'import aux bons profils', function () {
    $pair = pair();
    $admin = admin();
    $super = superAdmin();
    $droit = DemandeDroit::factory()->create();
    $run = new ImportRun;

    expect($pair->can('viewAny', DemandeDroit::class))->toBeFalse()->and($admin->can('view', $droit))->toBeTrue()
        ->and($admin->can('viewAny', ImportRun::class))->toBeFalse()->and($super->can('viewAny', ImportRun::class))->toBeTrue()
        ->and($pair->can('viewAny', ImportRun::class))->toBeFalse()
        ->and($run)->toBeInstanceOf(ImportRun::class);
});

it('sème les référentiels de façon idempotente sans écraser un libellé édité', function () {
    $this->seed(ReferentielsSeeder::class);
    $this->seed(ReferentielsSeeder::class);

    expect(TypeService::count())->toBe(3)->and(CategorieCas::count())->toBe(2)->and(TypeViolence::count())->toBe(4);
    TypeService::query()->where('slug', 'consultations')->update(['libelle' => 'Consultations médicales']);
    $this->seed(ReferentielsSeeder::class);
    expect(TypeService::count())->toBe(3)->and(TypeService::query()->where('slug', 'consultations')->value('libelle'))->toBe('Consultations médicales');
});

it('sème les paramètres avec une rétention illimitée et les seuils provisoires', function () {
    $this->seed(ParametresSeeder::class);
    $this->seed(ParametresSeeder::class);

    expect(Parametre::query()->where('cle', 'retention.victimes_mois')->value('valeur'))->toBeNull()
        ->and(Parametre::query()->where('cle', 'retention.messages_mois')->value('valeur'))->toBeNull()
        ->and(Parametre::query()->where('cle', 'victimes.age_majorite')->value('valeur'))->toBe('18')
        ->and(Parametre::query()->where('cle', 'export.seuil_confidentialite_mineurs')->value('valeur'))->toBe('10')
        ->and(DB::table('parametres')->where('cle', 'securite.tentatives_max')->count())->toBe(1);
});

it('sème deux textes de consentement versionnés, sans doublon', function () {
    $this->seed(TexteConsentementSeeder::class);
    $this->seed(TexteConsentementSeeder::class);

    expect(TexteConsentement::count())->toBe(2)
        ->and(TexteConsentement::query()->actifPour(TypeTexteConsentement::Mineur)->count())->toBe(1);
});

it('sème la base complète hors local sans comptes de démonstration, et refuse DemoSeeder hors local', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(0)->and(TypeViolence::count())->toBe(4)->and(TexteConsentement::count())->toBe(2);
    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class);
});

it('génère les dossiers synthétiques de démonstration en local uniquement', function () {
    $this->app['env'] = 'local';
    $this->seed(DemoSeeder::class);

    expect(Victime::count())->toBe(30)->and(Cas::count())->toBe(60)
        ->and(User::query()->where('email', 'not like', '%.invalid')->count())->toBe(0)
        ->and(Victime::query()->where('email_hash', null)->count())->toBe(0);
    $this->seed(DemoSeeder::class);
    expect(Victime::count())->toBe(30);
});

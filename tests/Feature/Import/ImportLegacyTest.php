<?php

declare(strict_types=1);

use App\Domain\Enums\Genre;
use App\Domain\Enums\SituationMatrimoniale;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutImport;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TrancheAge;
use App\Models\ArchiveActiviteLegacy;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\Consentement;
use App\Models\Conversation;
use App\Models\ImportAnomalie;
use App\Models\ImportMapping;
use App\Models\ImportRun;
use App\Models\Message;
use App\Models\Parametre;
use App\Models\SuiviCas;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Tests\Fixtures\LegacyDumpFactory;

// Import des données historiques, éprouvé sur un dump ENTIÈREMENT FICTIF (aucune donnée réelle, aucun .sql versionné).

const PERSONNEL_FICTIF = ['Aïcha', 'Bako', 'Chantal', 'Dodo', 'Edem', 'awa.fictive', 'koffi.fictif', 'aicha@', '97000001', '96000001', 'Imaginaire', 'Mineur-Fictif', '1 rue Imaginaire'];

function dumpFictif(?string $contenu = null): string
{
    $dossier = dossierTemporaire();
    $chemin = $dossier.'/legacy-fictif.sql';
    file_put_contents($chemin, $contenu ?? LegacyDumpFactory::contenu());

    return $chemin;
}

/** Lance la commande et renvoie l'exécution la plus récente (null si rien n'a été conservé). */
function importer(array $options, int $code = 0): ?ImportRun
{
    test()->artisan('besypo:import-legacy', $options)->assertExitCode($code);

    return ImportRun::query()->latest('id')->first();
}

function enProduction(): void
{
    app()['env'] = 'production';
}

function tableau(ImportRun $run, string $table): array
{
    return $run->rapport['tables'][$table];
}

it('refuse hors production sans --anonymize et n\'écrit rien', function () {
    importer(['--dump' => dumpFictif()], 1);

    expect(ImportRun::count())->toBe(0)->and(User::count())->toBe(0)->and(Victime::count())->toBe(0);
});

it('refuse en production sans confirmation de sauvegarde, mais autorise la simulation', function () {
    enProduction();
    importer(['--dump' => dumpFictif()], 1);
    expect(ImportRun::count())->toBe(0);

    importer(['--dump' => dumpFictif(), '--dry-run' => true]);
});

it('refuse une source ambiguë, un dump hors format ou situé dans le dépôt', function () {
    enProduction();
    $this->artisan('besypo:import-legacy', ['--sauvegarde-confirmee' => true])->assertExitCode(1);
    $this->artisan('besypo:import-legacy', ['--dump' => dumpFictif(), '--connexion' => 'legacy', '--sauvegarde-confirmee' => true])->assertExitCode(1);

    $texte = dossierTemporaire().'/dump.txt';
    file_put_contents($texte, 'x');
    $this->artisan('besypo:import-legacy', ['--dump' => $texte, '--sauvegarde-confirmee' => true])->assertExitCode(1);

    $dansLeDepot = base_path('tests/Fixtures/dump-interdit.sql');
    file_put_contents($dansLeDepot, '-- vide');
    try {
        $this->artisan('besypo:import-legacy', ['--dump' => $dansLeDepot, '--sauvegarde-confirmee' => true])->assertExitCode(1);
    } finally {
        unlink($dansLeDepot);
    }
    expect(ImportRun::count())->toBe(0);
});

it('simule sans rien conserver et produit un rapport sans donnée personnelle', function () {
    enProduction();
    $rapport = dossierTemporaire().'/rapport.json';

    importer(['--dump' => dumpFictif(), '--dry-run' => true, '--rapport' => $rapport]);

    expect(ImportRun::count())->toBe(0)->and(User::count())->toBe(0)->and(Victime::count())->toBe(0)->and(Cas::count())->toBe(0)
        ->and(ImportMapping::count())->toBe(0)->and(ImportAnomalie::count())->toBe(0);
    $json = file_get_contents($rapport);
    $donnees = json_decode($json, true);
    expect($donnees['simulation'])->toBeTrue()->and($donnees['tables']['admin']['crees'])->toBe(5)->and($donnees['parite']['comptes_egaux'])->toBeTrue();
    foreach (PERSONNEL_FICTIF as $valeur) {
        expect($json)->not->toContain($valeur);
    }
});

it('importe les 10 tables avec les règles de nettoyage du mapping (valeurs réelles, jeu fictif)', function () {
    enProduction();
    $run = importer(['--dump' => dumpFictif(), '--sauvegarde-confirmee' => true]);

    expect($run->statut)->toBe(StatutImport::Termine)->and($run->rapport['parite']['comptes_egaux'])->toBeTrue()
        ->and($run->source_empreinte)->toHaveLength(64);
    foreach (LegacyDumpFactory::ATTENDU as $table => $attendu) {
        $stats = tableau($run, $table);
        foreach ($attendu as $cle => $valeur) {
            expect($stats[$cle])->toBe($valeur, "{$table}.{$cle}");
        }
        expect($stats['parite_ok'])->toBeTrue();
    }
    expect(tableau($run, 'users')['non_repris'])->toBe(3)
        ->and(tableau($run, 'violence_type')['fusionnes'])->toBe(3)->and(tableau($run, 'violence_type')['crees'])->toBe(1)
        ->and($run->rapport['champs_non_repris']['users.sms_code'])->toBe(2)
        ->and($run->rapport['champs_non_repris']['admin.password'])->toBe(6);

    // Utilisateurs : mots de passe jamais repris, aucune promotion admin, rôles et statuts selon type_admin.
    $awa = User::query()->where('legacy_id', 1)->firstOrFail();
    expect($awa->email)->toBe('awa.fictive@example.invalid')->and($awa->prenom)->toBe('Awa')->and($awa->nom)->toBe('Fictive')
        ->and($awa->telephone)->toBe('+22997000001')->and($awa->adresse)->toBe('1 rue Imaginaire')
        ->and($awa->statut)->toBe(StatutUtilisateur::EnAttente)->and($awa->estPair())->toBeTrue()->and($awa->genre)->toBe(Genre::Feminin);
    expect(User::query()->whereNotNull('password')->count())->toBe(0)
        ->and(User::query()->where('legacy_id', 2)->value('email'))->toBe('koffi.fictif@example.invalid')
        ->and(User::query()->where('legacy_id', 3)->exists())->toBeFalse()
        ->and(User::role(['admin', 'super_admin'])->count())->toBe(0);
    $invite = User::query()->where('legacy_id', 4)->firstOrFail();
    $public = User::query()->where('legacy_id', 5)->firstOrFail();
    expect($invite->statut)->toBe(StatutUtilisateur::Archive)->and($invite->roles)->toHaveCount(0)
        ->and($public->statut)->toBe(StatutUtilisateur::Archive)->and($public->roles)->toHaveCount(0)->and($public->email)->toBe('inscrit-public@import.invalid');
    $six = User::query()->where('legacy_id', 6)->firstOrFail();
    expect($six->telephone)->toBeNull()->and($six->prenom)->toBe('À compléter');
    expect(User::query()->where('email', 'non-affecte@import.invalid')->firstOrFail()->statut)->toBe(StatutUtilisateur::Archive);

    // Victimes : codes par année, repli d'e-mail, normalisations, mineur, orphelin, consentement non démontré.
    $v = fn (int $id) => Victime::query()->where('legacy_id', $id)->firstOrFail();
    expect(Victime::count())->toBe(6)
        ->and($v(1)->code)->toBe('VIC-2023-00001')->and($v(2)->code)->toBe('VIC-2024-00001')->and($v(5)->code)->toBe('VIC-2024-00004')
        ->and($v(1)->prenom)->toBe('Aïcha')->and($v(1)->telephone)->toBe('+22996000001')->and($v(1)->situation_matrimoniale)->toBe(SituationMatrimoniale::Celibataire)
        ->and($v(1)->annee_naissance)->toBe(1990)->and($v(1)->created_at->toDateString())->toBe('2023-03-01')
        ->and($v(2)->email)->toBe('victime2.compte@example.invalid')->and($v(2)->situation_matrimoniale)->toBe(SituationMatrimoniale::Marie)
        ->and($v(3)->pair_referent_id)->toBe(User::query()->where('email', 'non-affecte@import.invalid')->value('id'))->and($v(3)->a_verifier)->toBeTrue()
        ->and($v(3)->situation_matrimoniale)->toBe(SituationMatrimoniale::NonPrecise)->and($v(3)->date_naissance)->toBeNull()
        ->and($v(4)->tranche_age)->toBe(TrancheAge::De15A17)->and($v(4)->a_verifier)->toBeTrue()
        ->and($v(5)->email)->toBeNull()->and($v(5)->telephone)->toBeNull()->and($v(5)->date_naissance)->toBeNull()
        ->and($v(6)->prenom)->toBe('Non renseigné')
        ->and($v(1)->pair_referent_id)->toBe($awa->id);
    expect(Consentement::count())->toBe(6)
        ->and(Consentement::query()->where('source', 'import_legacy')->where('accorde', true)->count())->toBe(6)
        ->and(Victime::query()->where('consentement_actif', true)->count())->toBe(0);

    // Cas : nouveaux numéros par ordre de création, entités décodées, valeurs de repli, services.
    $c = fn (int $id) => Cas::query()->where('legacy_id', $id)->firstOrFail();
    expect(Cas::count())->toBe(4)
        ->and($c(1)->numero)->toBe('CAS-2023-00001')->and($c(2)->numero)->toBe('CAS-2024-00001')->and($c(4)->numero)->toBe('CAS-2024-00002')->and($c(5)->numero)->toBe('CAS-2024-00003')
        ->and($c(1)->numero_legacy)->toBe('CAS#4521')->and($c(2)->numero_legacy)->toBe('CAS#4521')
        ->and($c(1)->recit)->toBe('Il m\'a dit & menacé')->and($c(2)->recit)->toBe('xTexte fictif')
        ->and($c(2)->date_faits->toDateString())->toBe('2024-02-03')
        ->and($c(1)->statut)->toBe(StatutCas::EnCours)->and($c(4)->statut)->toBe(StatutCas::Ouvert)
        ->and($c(1)->pair_responsable_id)->toBe($awa->id)->and($c(1)->categorie->libelle)->toBe('Rejet au travail')
        ->and($c(4)->typeViolence->libelle)->toBe('Non précisé')->and($c(4)->typeViolence->actif)->toBeFalse()
        ->and($c(1)->derniere_activite_le->toDateTimeString())->toBe('2023-03-06 10:00:00')
        ->and($c(1)->typesService()->pluck('slug')->all())->toBe(['ecoute-et-conseils'])
        ->and($c(5)->typesService()->count())->toBe(2)->and($c(4)->typesService()->count())->toBe(0);
    expect(TypeViolence::query()->where('legacy_id', 4)->value('actif'))->toBeFalse()
        ->and(CategorieCas::query()->where('libelle', 'Harcèlement')->exists())->toBeTrue();

    // Suivis, journal, chat, paramètres.
    expect(SuiviCas::count())->toBe(4)->and(SuiviCas::query()->where('legacy_id', 1)->first()->action)->toBe('Appel & écoute')
        ->and(SuiviCas::query()->where('legacy_id', 1)->value('auteur_id'))->toBeNull()
        ->and(mb_strlen((string) SuiviCas::query()->where('legacy_id', 6)->value('qualification')))->toBe(255)
        ->and(SuiviCas::query()->where('legacy_id', 3)->first()->date_suivi->toDateString())->toBe($c(2)->ouvert_le->toDateString());
    expect(ArchiveActiviteLegacy::count())->toBe(2)->and(ArchiveActiviteLegacy::query()->where('legacy_id', 1)->first()->texte)->toBe('Ajout du pair Awa Fictive')
        ->and(ArchiveActiviteLegacy::query()->where('legacy_id', 2)->value('auteur_id'))->toBeNull();
    expect(Conversation::query()->archives()->count())->toBe(3)->and(Conversation::query()->where('type', '!=', 'archive_victime')->count())->toBe(0)
        ->and(Message::count())->toBe(4)
        ->and(Message::query()->where('legacy_id', 5)->first()->de_victime)->toBeTrue()->and(Message::query()->where('legacy_id', 5)->value('user_id'))->toBeNull()
        ->and(Message::query()->where('legacy_id', 1)->first()->lu_le)->not->toBeNull()->and(Message::query()->where('legacy_id', 3)->first()->lu_le)->toBeNull()
        ->and(Message::query()->where('legacy_id', 3)->first()->contenu)->toBe('Relance fictive & suite');
    expect(Parametre::query()->where('cle', 'organisation.nom')->value('valeur'))->toBe('Association Fictive');

    // Anomalies : codes attendus, jamais de donnée personnelle.
    $codes = ImportAnomalie::query()->pluck('code')->unique()->all();
    expect($codes)->toContain('email_doublon', 'role_guest', 'compte_suspect', 'email_absent', 'telephone_doublon', 'pair_orphelin', 'victime_introuvable', 'cas_introuvable', 'libelle_doublon', 'date_invalide', 'valeur_inconnue', 'tronque', 'chat_participants_inconnus', 'mineur_a_revoir');
    $messages = ImportAnomalie::query()->get()->map(fn ($a) => $a->message.json_encode($a->donnees))->implode(' ');
    foreach (PERSONNEL_FICTIF as $valeur) {
        expect($messages)->not->toContain($valeur);
    }
    expect($run->rapport['correspondance_numeros_cas'])->toHaveCount(4);
});

it('est idempotent : une seconde exécution ne crée rien et ne change aucun numéro', function () {
    enProduction();
    $dump = dumpFictif();
    $premier = importer(['--dump' => $dump, '--sauvegarde-confirmee' => true]);
    $comptes = fn () => [User::count(), Victime::count(), Cas::count(), SuiviCas::count(), Message::count(), Conversation::count(), Consentement::count(), ArchiveActiviteLegacy::count(), CategorieCas::count(), TypeViolence::count(), ImportMapping::count()];
    $avant = $comptes();
    $numeros = Cas::query()->orderBy('legacy_id')->pluck('numero', 'legacy_id')->all();

    $second = importer(['--dump' => $dump, '--sauvegarde-confirmee' => true]);

    expect($comptes())->toBe($avant)->and(Cas::query()->orderBy('legacy_id')->pluck('numero', 'legacy_id')->all())->toBe($numeros)
        ->and($second->id)->not->toBe($premier->id)->and($second->rapport['parite']['comptes_egaux'])->toBeTrue();
    foreach (['admin', 'profile', 'cas', 'suivicas', 'logs', 'chat_message'] as $table) {
        $stats = tableau($second, $table);
        expect($stats['crees'])->toBe(0, $table)->and($stats['erreurs'])->toBe(0)
            ->and($stats['inchanges'])->toBe(LegacyDumpFactory::ATTENDU[$table]['crees']);
    }
});

it('ne met à jour une ligne modifiée à la source qu\'avec --update, sans changer son numéro', function () {
    enProduction();
    importer(['--dump' => dumpFictif(), '--sauvegarde-confirmee' => true]);
    $numero = Cas::query()->where('legacy_id', 2)->value('numero');
    $modifie = dumpFictif(str_replace('Texte fictif', 'Texte corrigé fictif', LegacyDumpFactory::contenu()));

    $sans = importer(['--dump' => $modifie, '--sauvegarde-confirmee' => true]);
    expect(tableau($sans, 'cas')['modifies_ignores'])->toBe(1)->and(Cas::query()->where('legacy_id', 2)->first()->recit)->toBe('xTexte fictif');

    $avec = importer(['--dump' => $modifie, '--sauvegarde-confirmee' => true, '--update' => true]);
    expect(tableau($avec, 'cas')['mis_a_jour'])->toBe(1)
        ->and(Cas::query()->where('legacy_id', 2)->first()->recit)->toBe('xTexte corrigé fictif')
        ->and(Cas::query()->where('legacy_id', 2)->value('numero'))->toBe($numero)
        ->and(Cas::count())->toBe(4);
});

it('anonymise tout hors production, de façon déterministe, en conservant la structure', function () {
    $dump = dumpFictif();
    $run = importer(['--dump' => $dump, '--anonymize' => true]);

    expect($run->anonymise)->toBeTrue();
    foreach (LegacyDumpFactory::ATTENDU as $table => $attendu) {
        expect(tableau($run, $table)['crees'])->toBe($attendu['crees'], $table);
    }
    $noms = Victime::query()->orderBy('legacy_id')->get()->map(fn (Victime $v) => $v->prenom.'|'.$v->nom.'|'.$v->email)->all();
    $secret = collect(Victime::all())->map(fn (Victime $v) => implode(' ', [$v->prenom, $v->nom, $v->email, $v->telephone, $v->adresse, $v->date_naissance]))->implode(' ');
    $secret .= User::all()->map(fn (User $u) => implode(' ', [$u->prenom, $u->nom, $u->email, $u->telephone, $u->adresse]))->implode(' ');
    $secret .= Cas::all()->pluck('recit')->implode(' ').SuiviCas::all()->map(fn ($s) => $s->action.$s->suivi.$s->qualification)->implode(' ');
    $secret .= Message::all()->pluck('contenu')->implode(' ').ArchiveActiviteLegacy::all()->pluck('texte')->implode(' ');
    foreach (PERSONNEL_FICTIF as $valeur) {
        expect($secret)->not->toContain($valeur);
    }
    expect($secret)->not->toContain('menacé')->and($secret)->not->toContain('Texte fictif');
    // Dates, genre, catégorie, ville et associations conservés.
    $v1 = Victime::query()->where('legacy_id', 1)->firstOrFail();
    expect($v1->genre)->toBe(Genre::Feminin)->and($v1->ville)->toBe('Cotonou')->and($v1->created_at->toDateString())->toBe('2023-03-01')
        ->and(abs($v1->annee_naissance - 1990))->toBeLessThanOrEqual(1)
        ->and(Cas::query()->where('legacy_id', 1)->first()->date_faits->toDateString())->toBe('2023-03-02')
        ->and(Cas::query()->where('legacy_id', 1)->first()->victime->legacy_id)->toBe(1)
        ->and(Message::query()->where('legacy_id', 5)->first()->de_victime)->toBeTrue();

    // Déterminisme : un nouvel import après retour arrière redonne exactement les mêmes valeurs fictives.
    $this->artisan('besypo:import-legacy', ['--rollback' => $run->ulid])->assertExitCode(0);
    importer(['--dump' => $dump, '--anonymize' => true]);
    expect(Victime::query()->orderBy('legacy_id')->get()->map(fn (Victime $v) => $v->prenom.'|'.$v->nom.'|'.$v->email)->all())->toBe($noms);
});

it('annule une exécution : supprime ce qu\'elle a créé, garde les référentiels semés, permet de recommencer', function () {
    $dump = dumpFictif();
    $run = importer(['--dump' => $dump, '--anonymize' => true]);
    expect(Victime::count())->toBe(6);

    $this->artisan('besypo:import-legacy', ['--rollback' => $run->ulid])->assertExitCode(0);

    expect(Victime::count())->toBe(0)->and(Cas::count())->toBe(0)->and(SuiviCas::count())->toBe(0)->and(Message::count())->toBe(0)
        ->and(Conversation::count())->toBe(0)->and(User::count())->toBe(0)->and(ArchiveActiviteLegacy::count())->toBe(0)
        ->and(Consentement::count())->toBe(0)->and(ImportMapping::count())->toBe(0)
        ->and(CategorieCas::query()->where('libelle', 'Harcèlement')->exists())->toBeFalse()
        ->and(CategorieCas::query()->where('libelle', 'Rejet au travail')->exists())->toBeTrue()
        ->and($run->fresh()->statut)->toBe(StatutImport::Annule);
    $this->artisan('besypo:import-legacy', ['--rollback' => $run->ulid])->assertExitCode(1);
    $this->artisan('besypo:import-legacy', ['--rollback' => 'inconnu'])->assertExitCode(1);

    importer(['--dump' => $dump, '--anonymize' => true]);
    expect(Victime::count())->toBe(6)->and(Cas::count())->toBe(4);
});

it('lit aussi un dump compressé et refuse deux imports simultanés', function () {
    $gz = LegacyDumpFactory::ecrire(dossierTemporaire(), true);
    $run = importer(['--dump' => $gz, '--anonymize' => true, '--dry-run' => true]);
    expect(ImportRun::count())->toBe(0);

    (new ImportRun)->forceFill(['statut' => StatutImport::EnCours, 'environnement' => 'testing', 'anonymise' => true])->save();
    $this->artisan('besypo:import-legacy', ['--dump' => $gz, '--anonymize' => true])->assertExitCode(1);
    expect($run)->toBeNull();
});

it('tolère une table absente ou une colonne manquante sans interrompre l\'import', function () {
    $sans = preg_replace('/DROP TABLE IF EXISTS `logs`;.*?UNLOCK TABLES;\n/s', '', LegacyDumpFactory::contenu());
    $run = importer(['--dump' => dumpFictif((string) $sans), '--anonymize' => true]);

    expect(ArchiveActiviteLegacy::count())->toBe(0)->and(Victime::count())->toBe(6)
        ->and(ImportAnomalie::query()->where('code', 'table_absente')->where('table_legacy', 'logs')->count())->toBe(1)
        ->and($run->statut)->toBe(StatutImport::Termine);
});

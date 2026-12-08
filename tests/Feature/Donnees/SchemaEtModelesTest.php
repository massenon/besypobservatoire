<?php

declare(strict_types=1);

use App\Domain\Enums\TrancheAge;
use App\Domain\Enums\TypeConversation;
use App\Domain\Exceptions\ReferentielUtilise;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\Consentement;
use App\Models\Conversation;
use App\Models\DemandeDroit;
use App\Models\Message;
use App\Models\PieceJointe;
use App\Models\SuiviCas;
use App\Models\TexteConsentement;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use App\Services\Chiffrement\Empreintes;
use App\Services\Numerotation\GenerateurNumero;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Phase 2 : schéma, relations, contraintes, chiffrement, empreintes, numérotation, consentement, mineurs.

it('crée toutes les tables du schéma cible', function () {
    $tables = ['users', 'invitations', 'demandes_acces', 'categories_cas', 'types_violence', 'types_service', 'victimes', 'textes_consentement',
        'consentements', 'cas', 'cas_types_service', 'suivis_cas', 'conversations', 'conversation_participants', 'messages', 'pieces_jointes',
        'parametres', 'sequences_numeros', 'demandes_droits', 'exports', 'archives_activite_legacy', 'import_runs', 'import_mappings', 'import_anomalies'];
    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("table {$table}");
    }
    expect(Schema::hasColumns('users', ['formation_mineurs_validee_le', 'legacy_id']))->toBeTrue();
    expect(Schema::hasColumns('victimes', ['nom_hash', 'telephone_hash', 'email_hash', 'orientation_sexuelle', 'identite_genre', 'tranche_age', 'a_verifier', 'retention_jusqua']))->toBeTrue();
});

it('relie victimes, cas, suivis, services et référentiels', function () {
    $pair = User::factory()->create();
    $victime = Victime::factory()->pourPair($pair)->create();
    $cas = Cas::factory()->pourVictime($victime)->create();
    $service = TypeService::factory()->create();
    $cas->typesService()->attach($service);
    $a = SuiviCas::factory()->create(['cas_id' => $cas->id, 'date_suivi' => now()->subDay()]);
    $b = SuiviCas::factory()->create(['cas_id' => $cas->id, 'date_suivi' => now()]);

    $cas = Cas::query()->with(['victime.pairReferent', 'suivis', 'typesService', 'categorie', 'typeViolence', 'pairResponsable'])->findOrFail($cas->id);
    expect($cas->victime->is($victime))->toBeTrue()
        ->and($cas->victime->pairReferent->is($pair))->toBeTrue()
        ->and($cas->suivis->pluck('id')->all())->toBe([$a->id, $b->id])
        ->and($cas->typesService->pluck('id')->all())->toBe([$service->id])
        ->and($cas->categorie)->toBeInstanceOf(CategorieCas::class)
        ->and($cas->typeViolence)->toBeInstanceOf(TypeViolence::class)
        ->and($victime->cas()->count())->toBe(1);
});

it('rattache une pièce jointe par alias polymorphe', function () {
    $victime = Victime::factory()->create();
    $piece = PieceJointe::factory()->create(['attachable_type' => 'victime', 'attachable_id' => $victime->id]);

    expect($piece->fresh()->attachable)->toBeInstanceOf(Victime::class)
        ->and(DB::table('pieces_jointes')->value('nom_original'))->not->toContain('document-test');
});

it('interdit en base la suppression d\'un pair, d\'une victime ou d\'un référentiel utilisés (RESTRICT)', function () {
    $cas = Cas::factory()->create();

    expect(fn () => DB::table('users')->where('id', $cas->pair_responsable_id)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('victimes')->where('id', $cas->victime_id)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('types_violence')->where('id', $cas->type_violence_id)->delete())->toThrow(QueryException::class);
});

it('refuse de supprimer un élément de référentiel utilisé et accepte la désactivation', function () {
    $cas = Cas::factory()->create();
    $type = $cas->typeViolence;

    expect(fn () => $type->delete())->toThrow(ReferentielUtilise::class);
    $type->update(['actif' => false]);
    expect(TypeViolence::actifs()->whereKey($type->id)->exists())->toBeFalse();

    $libre = CategorieCas::factory()->create();
    $libre->delete();
    expect(CategorieCas::query()->whereKey($libre->id)->exists())->toBeFalse();
});

it('impose l\'unicité du libellé des référentiels', function () {
    CategorieCas::factory()->create(['libelle' => 'Rejet scolaire', 'slug' => 'rejet-scolaire']);

    expect(fn () => CategorieCas::factory()->create(['libelle' => 'Rejet scolaire', 'slug' => 'autre']))->toThrow(QueryException::class);
});

it('chiffre les champs sensibles en base et les relit en clair', function () {
    $victime = Victime::factory()->create([
        'prenom' => 'Prénom-Secret', 'nom' => 'Nom-Secret', 'telephone' => '+22990000001', 'email' => 'secret@exemple.invalid',
        'adresse' => 'Adresse-Secrete', 'orientation_sexuelle' => 'Orientation-Secrete', 'identite_genre' => 'Identite-Secrete',
        'date_naissance' => '1990-04-05',
    ]);
    $brut = (array) DB::table('victimes')->where('id', $victime->id)->first();

    foreach (['prenom', 'nom', 'telephone', 'email', 'adresse', 'orientation_sexuelle', 'identite_genre', 'date_naissance'] as $champ) {
        expect($brut[$champ])->not->toBeNull()->and($brut[$champ])->not->toContain('Secret')->not->toContain('secret@')->not->toContain('1990')->not->toContain('+2299');
    }
    $relue = Victime::query()->findOrFail($victime->id);
    expect($relue->prenom)->toBe('Prénom-Secret')->and($relue->orientation_sexuelle)->toBe('Orientation-Secrete')
        ->and($relue->annee_naissance)->toBe(1990);

    $cas = Cas::factory()->create(['recit' => 'Récit-Confidentiel']);
    $suivi = SuiviCas::factory()->create(['cas_id' => $cas->id, 'action' => 'Action-Confidentielle', 'suivi' => 'Suivi-Confidentiel']);
    $message = Message::factory()->create(['contenu' => 'Message-Confidentiel']);
    expect(DB::table('cas')->value('recit'))->not->toContain('Confidentiel')
        ->and(DB::table('suivis_cas')->value('action'))->not->toContain('Confidentielle')
        ->and(DB::table('suivis_cas')->value('suivi'))->not->toContain('Confidentiel')
        ->and(DB::table('messages')->value('contenu'))->not->toContain('Confidentiel')
        ->and($suivi->fresh()->suivi)->toBe('Suivi-Confidentiel')
        ->and($message->fresh()->contenu)->toBe('Message-Confidentiel');
});

it('calcule des empreintes HMAC normalisées et retrouve une victime par nom, téléphone ou e-mail exacts', function () {
    $victime = Victime::factory()->create(['prenom' => 'Éloïse', 'nom' => 'DUPONT-Fictive', 'telephone' => '+229 90 00 00 09', 'email' => 'Eloise@Exemple.invalid']);
    Victime::factory()->create(['prenom' => 'Autre', 'nom' => 'Personne']);

    expect($victime->nom_hash)->toHaveLength(64)
        ->and(Victime::avecNom('eloise', 'dupont fictive')->pluck('id')->all())->toBe([$victime->id])
        ->and(Victime::avecTelephone('+22990000009')->pluck('id')->all())->toBe([$victime->id])
        ->and(Victime::avecEmail('eloise@exemple.invalid')->pluck('id')->all())->toBe([$victime->id])
        ->and(Victime::avecNom('Inconnue', 'Fictive')->count())->toBe(0);

    $victime->update(['telephone' => '+22990000010']);
    expect(Victime::avecTelephone('+22990000009')->count())->toBe(0)->and(Victime::avecTelephone('+22990000010')->count())->toBe(1);
});

it('dépend d\'une clé distincte et refuse de calculer sans clé', function () {
    $a = new Empreintes('cle-a');
    $b = new Empreintes('cle-b');
    expect($a->email('x@exemple.invalid'))->not->toBe($b->email('x@exemple.invalid'))
        ->and(fn () => (new Empreintes(''))->email('x@exemple.invalid'))->toThrow(RuntimeException::class);
});

it('numérote les cas CAS-AAAA-NNNNN sans doublon, par année', function () {
    $this->travelTo(now()->setDate(2026, 6, 1));
    $numeros = Cas::factory()->count(100)->create()->pluck('numero');

    expect($numeros->unique())->toHaveCount(100)
        ->and($numeros->first())->toBe('CAS-2026-00001')
        ->and($numeros->last())->toBe('CAS-2026-00100');

    $this->travelTo(now()->setDate(2027, 1, 2));
    expect(Cas::factory()->create()->numero)->toBe('CAS-2027-00001');
});

it('numérote les victimes et les demandes de droits', function () {
    $this->travelTo(now()->setDate(2026, 3, 1));
    $victime = Victime::factory()->create();
    $droit = DemandeDroit::factory()->create(['victime_id' => $victime->id]);

    expect($victime->code)->toBe('VIC-2026-00001')
        ->and($droit->reference)->toBe('DRT-2026-001')
        ->and($droit->echeance_le->toDateString())->toBe(now()->addDays(30)->toDateString())
        ->and(GenerateurNumero::formater('CAS', 2026, 42))->toBe('CAS-2026-00042');
});

it('versionne le consentement : texte publié immuable, retrait = nouvelle ligne, historique conservé', function () {
    $texte = TexteConsentement::factory()->create(['version' => 'v1']);
    expect(fn () => $texte->forceFill(['contenu' => 'Texte modifié'])->save())->toThrow(LogicException::class);

    $victime = Victime::factory()->create();
    $don = Consentement::factory()->create(['victime_id' => $victime->id, 'texte_id' => $texte->id, 'recueilli_le' => now()->subDay()]);
    $retrait = Consentement::factory()->create(['victime_id' => $victime->id, 'texte_id' => $texte->id, 'accorde' => false, 'recueilli_le' => now()]);

    expect(fn () => $don->forceFill(['accorde' => false])->save())->toThrow(LogicException::class);
    $historique = $victime->consentements()->with('texte')->get();
    expect($historique->pluck('id')->all())->toBe([$don->id, $retrait->id])
        ->and($historique->last()->accorde)->toBeFalse()
        ->and($historique->first()->texte->is($texte))->toBeTrue();
});

it('repère les mineurs depuis la date de naissance et ne conserve jamais orientation ni identité de genre', function () {
    $mineure = Victime::factory()->create(['date_naissance' => now()->subYears(16)->format('Y-m-d'), 'orientation_sexuelle' => 'x', 'identite_genre' => 'y']);
    $jeune = Victime::factory()->create(['date_naissance' => now()->subYears(10)->format('Y-m-d')]);
    $adulte = Victime::factory()->create(['date_naissance' => now()->subYears(30)->format('Y-m-d'), 'orientation_sexuelle' => 'x']);
    $inconnue = Victime::factory()->create(['date_naissance' => null]);

    expect($mineure->tranche_age)->toBe(TrancheAge::De15A17)->and($mineure->estMineur())->toBeTrue()
        ->and($mineure->fresh()->orientation_sexuelle)->toBeNull()->and($mineure->fresh()->identite_genre)->toBeNull()
        ->and($jeune->tranche_age)->toBe(TrancheAge::Moins15)
        ->and($adulte->tranche_age)->toBe(TrancheAge::Majeur)->and($adulte->fresh()->orientation_sexuelle)->toBe('x')
        ->and($inconnue->tranche_age)->toBe(TrancheAge::NonPrecise)->and($inconnue->estMineur())->toBeFalse();
});

it('garde les suivis et les messages en ajout seul, même pour une modification directe', function () {
    $suivi = SuiviCas::factory()->create();
    expect(fn () => $suivi->update(['suivi' => 'Réécrit']))->toThrow(LogicException::class)
        ->and(fn () => $suivi->delete())->toThrow(LogicException::class);
    $suivi->fresh()->forceFill(['masque' => true])->save();
    expect($suivi->fresh()->masque)->toBeTrue();

    $message = Message::factory()->create();
    expect(fn () => $message->forceFill(['contenu' => 'Réécrit'])->save())->toThrow(LogicException::class)
        ->and(fn () => $message->delete())->toThrow(LogicException::class);
    $message->fresh()->forceFill(['lu_le' => now()])->save();
    expect($message->fresh()->lu_le)->not->toBeNull();
});

it('distingue conversations actives et archives importées', function () {
    $pair = User::factory()->create();
    $active = Conversation::factory()->create(['type' => TypeConversation::Interne]);
    $active->participants()->attach($pair);
    $archive = Conversation::factory()->archive()->create();
    $archive->participants()->attach($pair);

    expect(Conversation::query()->de($pair)->pluck('id')->all())->toBe([$active->id])
        ->and(Conversation::query()->archives()->pluck('id')->all())->toBe([$archive->id])
        ->and($archive->estArchive())->toBeTrue();
});

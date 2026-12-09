<?php

declare(strict_types=1);

use App\Actions\Chat\CreerConversationInterne;
use App\Domain\Enums\DecisionDemande;
use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Livewire\Auth\Inscription;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\Consentement;
use App\Models\Conversation;
use App\Models\DemandeAcces;
use App\Models\TexteConsentement;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Database\Seeders\ReferentielsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TexteConsentementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Parity');
pest()->extend(TestCase::class)->in('Architecture', 'Unit');

/** Mot de passe de test (jamais un identifiant réel). */
const MDP_TEST = 'Un-mot-de-passe-de-test-solide-42';

/** Crée un utilisateur actif et vérifié avec le rôle donné. */
function utilisateur(RoleUtilisateur $role = RoleUtilisateur::Pair, array $attributs = [], bool $deuxFacteurs = false): User
{
    test()->seed(RolesAndPermissionsSeeder::class);

    $usine = User::factory()->state(['password' => Hash::make(MDP_TEST)]);
    if ($deuxFacteurs) {
        $usine = $usine->avecDoubleFacteur();
    }
    $user = $usine->create($attributs);
    $user->assignRole($role->value);

    return $user->fresh();
}

/** Utilisateur administrateur avec 2FA configurée (accès complet à la zone admin). */
function admin(array $attributs = []): User
{
    return utilisateur(RoleUtilisateur::Admin, $attributs, true);
}

function pair(array $attributs = []): User
{
    return utilisateur(RoleUtilisateur::Pair, $attributs);
}

/** Données valides pour l'inscription d'un pair (jamais une personne réelle). */
function donneesInscription(array $surcharge = []): array
{
    return array_merge([
        'prenom' => 'Awa',
        'nom' => 'Testeur',
        'genre' => 'feminin',
        'ville' => 'Cotonou',
        'pays' => 'Bénin',
        'email' => 'nouvelle.pair@besypo.invalid',
        'telephone' => '+22901234567',
        'motDePasse' => 'Une-phrase-secrete-longue-42',
        'motDePasseConfirmation' => 'Une-phrase-secrete-longue-42',
    ], $surcharge);
}

/** Remplit l'inscription jusqu'à l'étape 3 (délai anti-robot écoulé). */
function inscriptionJusquEtape3(array $surcharge = []): Testable
{
    $d = donneesInscription($surcharge);
    $t = Livewire\Livewire::test(Inscription::class);
    foreach (['prenom', 'nom', 'genre', 'ville', 'pays'] as $champ) {
        $t->set($champ, $d[$champ]);
    }
    $t->call('suivant')->assertSet('step', 2);
    foreach (['email', 'telephone', 'motDePasse', 'motDePasseConfirmation'] as $champ) {
        $t->set($champ, $d[$champ]);
    }
    $t->call('suivant')->assertSet('step', 3);
    test()->travel(5)->seconds();
    foreach (['accepteConfidentialite', 'accepteUsageDonnees', 'accepteConditions'] as $c) {
        $t->set($c, true);
    }

    return $t;
}

/** Compte `en_attente` avec sa demande, comme après l'étape 3. */
function demandeEnAttente(array $attributs = []): User
{
    test()->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->nonVerifie()->statut(StatutUtilisateur::EnAttente)->create($attributs);
    $user->assignRole(RoleUtilisateur::Pair->value);
    $d = new DemandeAcces;
    $d->forceFill(['user_id' => $user->id, 'decision' => DecisionDemande::EnAttente, 'ip_hash' => str_repeat('a', 64)])->save();

    return $user->fresh();
}

/** Dossier temporaire jetable (dumps fictifs, rapports), supprimé en fin de processus. */
function dossierTemporaire(): string
{
    $dossier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'besypo-test-'.bin2hex(random_bytes(6));
    mkdir($dossier);
    register_shutdown_function(function () use ($dossier): void {
        foreach (glob($dossier.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dossier);
    });

    return $dossier;
}

/** Textes de consentement actifs (adulte et mineur), nécessaires à tout enregistrement de victime. */
function textesConsentement(): void
{
    test()->seed(TexteConsentementSeeder::class);
}

/** Pair formé aux dossiers de mineurs (habilité). */
function pairFormeMineurs(array $attributs = []): User
{
    return pair(['formation_mineurs_validee_le' => now()] + $attributs);
}

/** Victime synthétique avec son consentement actif, rattachée au pair donné. */
function victimePour(User $pair, array $attributs = []): Victime
{
    textesConsentement();
    $victime = Victime::factory()->pourPair($pair)->create($attributs);
    $texte = TexteConsentement::query()->firstOrFail();
    $c = new Consentement;
    $c->forceFill([
        'victime_id' => $victime->id, 'texte_id' => $texte->id, 'accorde' => true, 'partage_autorise' => false, 'donnees_sensibles_autorise' => false,
        'moyen_recueil' => MoyenRecueil::Oral, 'recueilli_par_id' => $pair->id, 'recueilli_le' => now(),
    ])->save();

    return $victime->fresh();
}

/** Référentiels de base (catégories, violences, services) nécessaires à tout cas. */
function referentielsDeBase(): void
{
    test()->seed(ReferentielsSeeder::class);
}

/**
 * Données valides d'un cas pour les Actions (récit synthétique, jamais réel).
 *
 * @return array<string, mixed>
 */
function donneesCas(array $surcharge = []): array
{
    referentielsDeBase();

    return array_merge([
        'date_faits' => now()->subDays(3)->format('Y-m-d'),
        'heure_faits' => '14:30',
        'lieu' => 'Cotonou',
        'categorie_id' => CategorieCas::query()->orderBy('id')->value('id'),
        'type_violence_id' => TypeViolence::query()->orderBy('id')->value('id'),
        'recit' => 'Récit synthétique de test, sans aucune donnée réelle.',
        'priorite' => 'normale',
        'danger_imminent' => false,
        'mesures_protection' => null,
    ], $surcharge);
}

/** Identifiants de services (au moins un) pour les Actions. */
function servicesCas(int $combien = 1): array
{
    referentielsDeBase();

    return TypeService::query()->orderBy('id')->limit($combien)->pluck('id')->map(fn ($i) => (int) $i)->all();
}

/** Cas synthétique ouvert, rattaché à une victime consentante du pair donné (services inclus). */
function casPour(User $pair, array $attributs = [], ?Victime $victime = null): Cas
{
    referentielsDeBase();
    $victime ??= victimePour($pair);
    $cas = Cas::factory()->pourVictime($victime)->create($attributs + [
        'categorie_id' => CategorieCas::query()->orderBy('id')->value('id'),
        'type_violence_id' => TypeViolence::query()->orderBy('id')->value('id'),
        'derniere_activite_le' => now(),
    ]);
    $cas->typesService()->sync(servicesCas());

    return $cas->fresh();
}

/** Conversation interne de test entre deux membres du personnel (premier message inclus). */
function conversationEntre(User $a, User $b, string $sujet = 'Point de suivi'): Conversation
{
    return app(CreerConversationInterne::class)->handle($a, $b, $sujet, 'Bonjour, pouvez-vous regarder le dossier de la semaine ?');
}

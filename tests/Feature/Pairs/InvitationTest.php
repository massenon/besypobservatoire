<?php

declare(strict_types=1);

use App\Actions\Pairs\ChangerStatutPair;
use App\Actions\Pairs\InviterPair;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Livewire\Admin\Pairs\Fiche;
use App\Livewire\Auth\Invitation;
use App\Models\Invitation as InvitationModele;
use App\Models\User;
use App\Notifications\InvitationPair;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

// SCR-AUT-07 : première connexion d'un pair invité (jeton haché, usage unique, 72 h).

/** Crée un pair invité et renvoie [compte, jeton en clair tel que reçu par e-mail]. */
function pairInvite(?User $par = null, array $attributs = []): array
{
    Notification::fake();
    $par ??= admin();
    $invite = User::factory()->nonVerifie()->statut(StatutUtilisateur::EnAttente)->create(['password' => null] + $attributs);
    $invite->assignRole('pair');
    app(InviterPair::class)->handle($invite, $par);
    $jeton = null;
    Notification::assertSentTo($invite, InvitationPair::class, function (InvitationPair $n) use (&$jeton, $invite) {
        $lien = $n->toMail($invite)->actionUrl;
        $jeton = basename((string) parse_url($lien, PHP_URL_PATH));

        return true;
    });

    return [$invite, $jeton];
}

function activer(string $jeton, array $surcharge = [])
{
    $d = array_merge(['motDePasse' => 'Une-phrase-secrete-longue-42', 'motDePasseConfirmation' => 'Une-phrase-secrete-longue-42',
        'accepteConfidentialite' => true, 'accepteUsageDonnees' => true, 'accepteConditions' => true], $surcharge);
    $t = Livewire::test(Invitation::class, ['jeton' => $jeton]);
    foreach ($d as $k => $v) {
        $t->set($k, $v);
    }

    return $t->call('activer');
}

it('ne stocke que le SHA-256 du jeton, valable 72 heures', function () {
    [$invite, $jeton] = pairInvite();
    $ligne = InvitationModele::where('user_id', $invite->id)->firstOrFail();

    expect($jeton)->toHaveLength(48)->and($ligne->jeton_hash)->toBe(hash('sha256', $jeton))->and($ligne->jeton_hash)->not->toContain($jeton);
    expect($ligne->expire_le->diffInHours(now(), true))->toBeGreaterThan(71)->toBeLessThanOrEqual(72);
});

it('active le compte : mot de passe, charte acceptée avec version et date, e-mail vérifié, jeton consommé', function () {
    [$invite, $jeton] = pairInvite();

    $this->get("/invitation/{$jeton}")->assertOk()->assertSee('Activer mon compte');
    activer($jeton)->assertHasNoErrors()->assertRedirect('/connexion');

    $invite->refresh();
    expect($invite->statut)->toBe(StatutUtilisateur::Actif)->and($invite->password)->not->toBeNull()->and($invite->email_verified_at)->not->toBeNull()
        ->and($invite->engagement_version)->toBe(config('besypo.engagement.version'))->and($invite->engagement_accepte_le)->not->toBeNull();

    $this->post('/connexion', ['email' => $invite->email, 'password' => 'Une-phrase-secrete-longue-42']);
    $this->assertAuthenticatedAs($invite);
});

it('est à usage unique', function () {
    [, $jeton] = pairInvite();
    activer($jeton)->assertHasNoErrors();
    Livewire::test(Invitation::class, ['jeton' => $jeton])->assertSet('valide', false)->assertSeeHtml('Ce lien n\'est plus valable');
    activer($jeton, ['motDePasse' => 'Autre-phrase-secrete-longue-43', 'motDePasseConfirmation' => 'Autre-phrase-secrete-longue-43'])->assertSet('valide', false);
});

it('rejette un lien expiré, inconnu ou mal formé avec le même message', function () {
    [$invite, $jeton] = pairInvite();
    foreach ([str_repeat('a', 48), 'court', ''] as $faux) {
        Livewire::test(Invitation::class, ['jeton' => $faux === '' ? 'x' : $faux])->assertSet('valide', false)->assertSeeHtml('Ce lien n\'est plus valable');
    }
    $this->travel(73)->hours();
    Livewire::test(Invitation::class, ['jeton' => $jeton])->assertSet('valide', false)->assertSeeHtml('Ce lien n\'est plus valable');
    expect($invite->fresh()->statut)->toBe(StatutUtilisateur::EnAttente);
});

it('exige un mot de passe solide, distinct des identifiants, et les trois engagements', function () {
    [$invite, $jeton] = pairInvite(attributs: ['prenom' => 'Zacharie']);
    activer($jeton, ['motDePasse' => 'court', 'motDePasseConfirmation' => 'court'])->assertHasErrors('motDePasse');
    activer($jeton, ['motDePasse' => 'Zacharie-phrase-longue-42', 'motDePasseConfirmation' => 'Zacharie-phrase-longue-42'])->assertHasErrors('motDePasse');
    activer($jeton, ['motDePasseConfirmation' => 'Differente-phrase-longue-42'])->assertHasErrors('motDePasseConfirmation');
    activer($jeton, ['accepteConfidentialite' => false])->assertHasErrors('accepteConfidentialite');
    expect($invite->fresh()->statut)->toBe(StatutUtilisateur::EnAttente);
});

it('invalide l\'ancien lien quand l\'invitation est renvoyée', function () {
    $admin = admin();
    [$invite, $ancien] = pairInvite($admin);
    Notification::fake();
    $this->actingAs($admin);

    Livewire::test(Fiche::class, ['pair' => $invite->ulid])->assertSeeHtml('Renvoyer l\'invitation')->call('renvoyerInvitation')->assertDispatched('toast', type: 'success');
    Livewire::test(Invitation::class, ['jeton' => $ancien])->assertSet('valide', false);
    Notification::assertSentTo($invite, InvitationPair::class);
});

it('ne permet pas d\'activer un compte déjà actif ou archivé par un ancien lien', function () {
    $admin = admin();
    [$invite, $jeton] = pairInvite($admin);
    app(ChangerStatutPair::class)->archiver($invite, $admin);
    Livewire::test(Invitation::class, ['jeton' => $jeton])->assertSet('valide', false);
    activer($jeton)->assertSet('valide', false);
    expect($invite->fresh()->password)->toBeNull();
});

it('ne renvoie d\'invitation qu\'aux comptes invités, pas aux inscriptions spontanées', function () {
    $admin = admin();
    $spontane = demandeEnAttente();
    expect(fn () => app(InviterPair::class)->handle($spontane, $admin))->toThrow(ActionPairRefusee::class);
});

it('masque la page d\'invitation aux utilisateurs connectés', function () {
    [, $jeton] = pairInvite();
    $this->actingAs(pair())->get("/invitation/{$jeton}")->assertRedirect();
});

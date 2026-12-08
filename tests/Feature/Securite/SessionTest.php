<?php

declare(strict_types=1);

// TS-06 : verrouillage et expiration (admin : 10 min / 30 min ; pair : 15 min / 60 min), déverrouillage, masquage rapide.
// Le client de test ne conserve pas les cookies : l'état de session est injecté par withSession().

/** État de session d'un utilisateur inactif depuis $minutes (début de session identique, sauf précision). */
function etatSession(int $minutes, array $en_plus = []): array
{
    return array_merge(['activite_a' => time() - $minutes * 60, 'debut_a' => time() - $minutes * 60], $en_plus);
}

it('verrouille un admin après 10 minutes d\'inactivité (état serveur)', function () {
    $admin = admin();

    $this->actingAs($admin)->withSession(etatSession(11))->get('/tableau-de-bord')->assertRedirect('/verrouillage');
    $this->actingAs($admin)->withSession(etatSession(11))->get('/admin/tableau-de-bord')->assertRedirect('/verrouillage');
    $this->actingAs($admin)->withSession(etatSession(11, ['verrouille' => 'inactivite']))->get('/verrouillage')->assertOk()->assertSee('Session verrouillée');
});

it('ne verrouille pas un admin avant 10 minutes', function () {
    $this->actingAs(admin())->withSession(etatSession(9))->get('/tableau-de-bord')->assertOk();
});

it('verrouille un pair après 15 minutes et pas après 11', function () {
    $pair = pair();

    $this->actingAs($pair)->withSession(etatSession(11))->get('/tableau-de-bord')->assertOk();
    $this->actingAs($pair)->withSession(etatSession(16))->get('/tableau-de-bord')->assertRedirect('/verrouillage');
});

it('déconnecte un admin après 30 minutes d\'inactivité et pas après 29', function () {
    $admin = admin();

    $this->actingAs($admin)->withSession(etatSession(29))->get('/tableau-de-bord')->assertRedirect('/verrouillage');
    $this->actingAs($admin)->withSession(etatSession(31))->get('/tableau-de-bord')->assertRedirect('/connexion?expire=1');
    $this->assertGuest();
});

it('déconnecte un pair après 60 minutes mais pas après 59', function () {
    $pair = pair();

    $this->actingAs($pair)->withSession(etatSession(59))->get('/tableau-de-bord')->assertRedirect('/verrouillage');
    $this->actingAs($pair)->withSession(etatSession(61))->get('/tableau-de-bord')->assertRedirect('/connexion?expire=1');
    $this->assertGuest();
});

it('applique la durée absolue (8 h admin, 12 h pair) même en cas d\'activité récente', function () {
    $this->actingAs(admin())->withSession(['debut_a' => time() - 9 * 3600, 'activite_a' => time() - 60])
        ->get('/tableau-de-bord')->assertRedirect('/connexion?expire=1');
    $this->assertGuest();

    $this->actingAs(pair())->withSession(['debut_a' => time() - 11 * 3600, 'activite_a' => time() - 60])
        ->get('/tableau-de-bord')->assertOk();
    $this->actingAs(pair())->withSession(['debut_a' => time() - 13 * 3600, 'activite_a' => time() - 60])
        ->get('/tableau-de-bord')->assertRedirect('/connexion?expire=1');
});

it('répond 423 aux requêtes JSON/Livewire d\'une session verrouillée', function () {
    $this->actingAs(pair())->withSession(etatSession(1, ['verrouille' => 'inactivite']))
        ->postJson('/session/ping')->assertStatus(423);
});

it('ne prolonge pas la session verrouillée : elle finit par expirer', function () {
    $this->actingAs(pair())->withSession(etatSession(61, ['verrouille' => 'inactivite']))
        ->get('/verrouillage')->assertRedirect('/connexion?expire=1');
});

it('verrouille la session côté serveur à la demande du script d\'inactivité', function () {
    $this->actingAs(pair())->withSession(etatSession(0))->postJson('/session/verrouiller')
        ->assertOk()->assertSessionHas('verrouille', 'inactivite');
});

it('déverrouille avec le bon mot de passe', function () {
    $this->actingAs(pair())->withSession(etatSession(1, ['verrouille' => 'inactivite']))
        ->post('/verrouillage', ['password' => MDP_TEST])
        ->assertRedirect('/tableau-de-bord')->assertSessionMissing('verrouille');
});

it('refuse un mauvais mot de passe puis déconnecte au 5e échec', function () {
    $pair = pair();

    foreach (range(1, 4) as $i) {
        $this->actingAs($pair)->withSession(etatSession(1, ['verrouille' => 'inactivite']))
            ->from('/verrouillage')->post('/verrouillage', ['password' => 'faux-'.$i])->assertSessionHasErrors('password');
    }
    $this->actingAs($pair)->withSession(etatSession(1, ['verrouille' => 'inactivite']))
        ->post('/verrouillage', ['password' => 'faux-5'])->assertRedirect('/connexion');
    $this->assertGuest();
});

it('verrouille immédiatement au masquage rapide', function () {
    $this->actingAs(pair())->withSession(etatSession(0))->postJson('/session/masquer')
        ->assertOk()->assertSessionHas('verrouille', 'masque');
});

it('affiche un écran de verrouillage neutre après masquage (sans nom de l\'application)', function () {
    $this->actingAs(pair())->withSession(etatSession(1, ['verrouille' => 'masque']))
        ->get('/verrouillage')->assertOk()->assertSee('Document')->assertDontSee('BESYP')->assertDontSee('Observatoire');
});

it('place le bouton et le raccourci de masquage rapide dans le gabarit application', function () {
    $this->actingAs(pair())->get('/tableau-de-bord')
        ->assertSee('data-quick-hide', false)
        ->assertSee('Alt+Shift+M', false)
        ->assertSee('id="bp-neutral"', false);
});

it('expose les durées de verrouillage au script d\'inactivité', function (callable $acteur, int $secondes) {
    $this->actingAs($acteur())->get('/tableau-de-bord')->assertSee('data-lock-after="'.$secondes.'"', false);
})->with([
    'admin' => [fn () => admin(), 600],
    'pair' => [fn () => pair(), 900],
]);

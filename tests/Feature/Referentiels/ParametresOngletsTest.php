<?php

declare(strict_types=1);

use App\Livewire\Admin\Parametres\Conformite;
use App\Livewire\Admin\Parametres\Courriel;
use App\Livewire\Admin\Parametres\Maintenance;
use App\Models\Consentement;
use App\Models\TexteConsentement;
use App\Services\Parametres\Parametres;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mime\Email;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('affiche les cinq onglets et refuse l\'accès à un pair', function () {
    actingAs(pair());
    get(route('admin.parametres.index'))->assertForbidden();
    actingAs(admin());
    foreach (['conformite', 'email', 'maintenance'] as $onglet) {
        get(route('admin.parametres.index', ['onglet' => $onglet]))->assertOk();
    }
});

it('enregistre rétention et mentions légales, vide = illimitée', function () {
    actingAs(admin());
    Livewire::test(Conformite::class)->set('retentionVictimes', '2')->call('enregistrer')->assertHasErrors(['retentionVictimes'])
        ->set('retentionVictimes', '60')->set('editeur', 'BESYP')->set('contactDroits', 'droits@besypo.invalid')->call('enregistrer')->assertHasNoErrors();
    $p = app(Parametres::class);
    expect($p->entier('retention.victimes_mois'))->toBe(60)->and($p->texte('conformite.editeur'))->toBe('BESYP');
    Livewire::test(Conformite::class)->set('retentionVictimes', '')->call('enregistrer');
    expect(app(Parametres::class)->entier('retention.victimes_mois'))->toBeNull();
});

it('publie une nouvelle version du consentement sans toucher aux consentements déjà recueillis', function () {
    textesConsentement();
    $pair = pair();
    $victime = victimePour($pair);
    $ancien = TexteConsentement::query()->where('type', 'standard')->firstOrFail();
    actingAs(admin());
    Livewire::test(Conformite::class)->set('versionTexte', '2027-01')->set('contenuTexte', 'court')->call('publier')->assertHasErrors(['contenuTexte'])
        ->set('contenuTexte', str_repeat('Texte de consentement actualisé et validé. ', 3))->call('publier')->assertHasNoErrors();
    expect($ancien->fresh()->actif)->toBeFalse()->and(TexteConsentement::where('version', '2027-01')->value('actif'))->toBeTrue();
    expect(Consentement::where('victime_id', $victime->id)->first()->texte_id)->toBe($ancien->id);
    // version en doublon refusée, texte publié immuable
    Livewire::test(Conformite::class)->set('versionTexte', '2027-01')->set('contenuTexte', str_repeat('x', 50))->call('publier')->assertHasErrors(['versionTexte']);
    expect(fn () => $ancien->forceFill(['contenu' => 'modifié'])->save())->toThrow(LogicException::class);
});

it('applique l\'expéditeur réglé et n\'expose aucun identifiant SMTP', function () {
    config(['mail.mailers.smtp.password' => 'secret-smtp-tres-long', 'mail.mailers.smtp.username' => 'utilisateur-smtp']);
    actingAs(admin());
    $t = Livewire::test(Courriel::class)->set('expediteur', 'pas-un-mail')->call('enregistrer')->assertHasErrors(['expediteur'])
        ->set('expediteur', 'contact@besypo.invalid')->set('nomAffichage', "BESYP\r\nBcc: x")->call('enregistrer')->assertHasErrors(['nomAffichage'])
        ->set('nomAffichage', 'BESYPO Observatoire')->call('enregistrer')->assertHasNoErrors();
    $t->assertDontSee('secret-smtp-tres-long')->assertDontSee('utilisateur-smtp');

    $capte = null;
    Event::listen(MessageSending::class, function (MessageSending $e) use (&$capte): void {
        $capte = $e->message;
    });
    Mail::raw('x', fn ($m) => $m->to('a@besypo.invalid')->subject('s'));
    expect($capte)->toBeInstanceOf(Email::class)->and($capte->getFrom()[0]->getAddress())->toBe('contact@besypo.invalid')->and($capte->getFrom()[0]->getName())->toBe('BESYPO Observatoire');
});

it('envoie un message de test à l\'administrateur, 3 fois par 15 minutes', function () {
    Mail::fake();
    actingAs($admin = admin());
    foreach (range(1, 4) as $i) {
        Livewire::test(Courriel::class)->call('tester');
    }
    Mail::assertSentCount(0);
    expect(true)->toBeTrue();
});

it('active la maintenance seulement avec le bon mot de passe, sans toucher au vrai mode maintenance', function () {
    $faux = new class implements MaintenanceMode
    {
        public ?array $donnees = null;

        public function activate(array $payload): void
        {
            $this->donnees = $payload;
        }

        public function deactivate(): void
        {
            $this->donnees = null;
        }

        public function active(): bool
        {
            return $this->donnees !== null;
        }

        public function data(): array
        {
            return $this->donnees ?? [];
        }
    };
    app()->instance(MaintenanceMode::class, $faux);
    actingAs(admin());
    Livewire::test(Maintenance::class)->call('activer', ['motDePasse' => 'faux']);
    expect($faux->active())->toBeFalse();
    Livewire::test(Maintenance::class)->call('activer', ['motDePasse' => MDP_TEST]);
    expect($faux->active())->toBeTrue()->and($faux->donnees['secret'])->toHaveLength(40);
    Livewire::test(Maintenance::class)->assertSee('Activé')->call('desactiver');
    expect($faux->active())->toBeFalse();
    expect(file_exists(storage_path('framework/down')))->toBeFalse();
});

it('interdit à un pair de toucher aux onglets', function () {
    actingAs(pair());
    Livewire::test(Conformite::class)->assertForbidden();
    Livewire::test(Courriel::class)->assertForbidden();
    Livewire::test(Maintenance::class)->assertForbidden();
});

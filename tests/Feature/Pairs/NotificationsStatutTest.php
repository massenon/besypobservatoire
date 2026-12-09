<?php

declare(strict_types=1);

use App\Actions\Pairs\ChangerStatutPair;
use App\Domain\Enums\StatutUtilisateur;
use App\Notifications\StatutCompteModifie;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\Notification;

it('prévient le pair par e-mail à la suspension, à la réactivation, à l\'archivage et à la restauration, sans motif ni donnée sensible', function () {
    Notification::fake();
    $admin = admin();
    $pair = pair();
    $action = app(ChangerStatutPair::class);

    $action->suspendre($pair, $admin, 'Motif interne confidentiel');
    $action->reactiver($pair->fresh(), $admin);
    $action->archiver($pair->fresh(), $admin, 'Autre motif interne');
    $action->restaurer($pair->fresh(), $admin);

    Notification::assertSentToTimes($pair, StatutCompteModifie::class, 4);
    Notification::assertSentTo($pair, StatutCompteModifie::class, function (StatutCompteModifie $n) use ($pair, $admin) {
        $texte = (string) json_encode($n->toMail($pair)->toArray());
        $rendu = (string) $n->toMail($pair)->render();

        return ! str_contains($texte.$rendu, 'interne') && ! str_contains($texte.$rendu, $admin->nom) && ! str_contains($texte.$rendu, 'VIC-') && ! str_contains($texte.$rendu, 'CAS-');
    });
});

it('envoie le bon objet selon le statut', function () {
    $pair = pair();
    expect((new StatutCompteModifie(StatutUtilisateur::Suspendu))->toMail($pair)->subject)->toBe('Votre compte est suspendu')
        ->and((new StatutCompteModifie(StatutUtilisateur::Archive))->toMail($pair)->subject)->toBe('Votre compte est archivé')
        ->and((new StatutCompteModifie(StatutUtilisateur::Actif))->toMail($pair)->subject)->toBe('Votre compte est réactivé')
        ->and((new StatutCompteModifie(StatutUtilisateur::Actif, true))->toMail($pair)->subject)->toBe('Votre compte est de nouveau actif');
});

it('ne défait pas le changement de statut si l\'envoi échoue', function () {
    $admin = admin();
    $pair = pair();
    app()->instance(Dispatcher::class, new class implements Dispatcher
    {
        public function send($notifiables, $notification): void
        {
            throw new RuntimeException('SMTP indisponible');
        }

        public function sendNow($notifiables, $notification, ?array $channels = null): void
        {
            throw new RuntimeException('SMTP indisponible');
        }
    });
    app(ChangerStatutPair::class)->suspendre($pair, $admin);
    expect($pair->fresh()->statut)->toBe(StatutUtilisateur::Suspendu);
});

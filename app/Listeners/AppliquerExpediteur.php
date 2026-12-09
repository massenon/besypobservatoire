<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Services\Parametres\Parametres;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;
use Throwable;

/** Applique l'expéditeur et le nom d'affichage réglés dans les paramètres (EX-PAR-03) ; en cas d'indisponibilité, l'expéditeur du .env reste. */
final class AppliquerExpediteur
{
    public function __construct(private readonly Parametres $parametres) {}

    public function handle(MessageSending $evenement): void
    {
        try {
            $adresse = $this->parametres->texte('email.expediteur');
            if ($adresse === null || $adresse === '' || filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) {
                return;
            }
            $nom = $this->parametres->texte('email.nom') ?: (string) config('mail.from.name');
            $evenement->message->from(new Address($adresse, $nom));
        } catch (Throwable) {
            // Base indisponible : on garde l'expéditeur de configuration.
        }
    }
}

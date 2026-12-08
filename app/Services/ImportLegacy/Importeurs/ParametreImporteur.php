<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\TypeParametre;
use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;
use App\Services\Parametres\Parametres;

/**
 * `system_setting` (ligne unique) vers `parametres`. Les valeurs non vides remplacent celles des seeders.
 * Hors production (anonymisation), les coordonnées de l'organisation sont remplacées par des valeurs neutres.
 */
final class ParametreImporteur
{
    private const CORRESPONDANCE = [
        'company_name' => 'organisation.nom',
        'website_name' => 'organisation.site',
        'website_url' => 'organisation.url',
        'contact' => 'organisation.contact',
        'email' => 'organisation.email',
        'phone_number' => 'organisation.telephone',
        'address' => 'organisation.adresse',
        'city' => 'organisation.ville',
        'state' => 'organisation.region',
        'country' => 'organisation.pays',
        'postal_code' => 'organisation.code_postal',
    ];

    private const NEUTRES = ['organisation.email' => 'contact@exemple.invalid', 'organisation.telephone' => '', 'organisation.contact' => '', 'organisation.adresse' => ''];

    public function table(): string
    {
        return 'system_setting';
    }

    public function executer(ContexteImport $ctx): void
    {
        if ($ctx->source->colonnes('system_setting') === null) {
            return;
        }
        $parametres = app(Parametres::class);

        foreach ($ctx->source->lignes('system_setting') as $ligne) {
            $ctx->lire('system_setting');
            $id = (int) ($ligne['id_system'] ?? 1);
            $empreinte = $ctx->empreinteLigne($ligne);
            $mapping = $ctx->mapping('system_setting', $id);
            if ($mapping !== null && $mapping->empreinte === $empreinte) {
                $ctx->compter('system_setting', 'inchanges');

                continue;
            }
            if ($mapping !== null && ! $ctx->miseAJour) {
                $ctx->compter('system_setting', 'modifies_ignores');

                continue;
            }
            foreach (self::CORRESPONDANCE as $colonne => $cle) {
                $valeur = Normaliseur::texteLibre($ligne[$colonne] ?? null);
                if ($valeur === null) {
                    continue;
                }
                if ($ctx->anonymise && array_key_exists($cle, self::NEUTRES)) {
                    $valeur = self::NEUTRES[$cle];
                }
                $parametres->definir($cle, 'organisation', $valeur, TypeParametre::Texte);
            }
            if ($mapping === null) {
                $ctx->enregistrerMapping('system_setting', $id, 'parametres', null, $empreinte, false);
                $ctx->compter('system_setting', 'crees');
            } else {
                $mapping->forceFill(['empreinte' => $empreinte])->save();
                $ctx->compter('system_setting', 'mis_a_jour');
            }
        }
    }
}

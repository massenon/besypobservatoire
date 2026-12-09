<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Fabrique les configurations des fenêtres de confirmation SweetAlert2 (voir resources/js/confirm.js).
 * Les textes sont posés côté navigateur en texte brut : aucune donnée n'est interprétée comme du HTML.
 */
final class Confirmation
{
    /**
     * @param  list<array<string, mixed>>  $champs
     * @param  list<mixed>  $args
     * @param  list<array<string, mixed>>  $suite
     * @return array<string, mixed>
     */
    public static function fenetre(string $titre, string $texte, string $confirmer, string $appel = 'executer', array $args = [], bool $danger = false, array $champs = [], array $suite = []): array
    {
        return array_filter([
            'titre' => $titre, 'texte' => $texte, 'confirmer' => $confirmer, 'appel' => $appel, 'args' => $args,
            'danger' => $danger, 'champs' => $champs, 'suite' => $suite,
        ], static fn ($v) => $v !== []);
    }

    /** @return array<string, mixed> */
    public static function zone(string $nom, string $label, bool $requis = false, ?string $aide = null): array
    {
        return ['nom' => $nom, 'type' => 'zone', 'label' => $label, 'requis' => $requis, 'aide' => $aide, 'max' => 255];
    }

    /** @return array<string, mixed> */
    public static function motDePasse(string $nom = 'motDePasse', string $label = 'Votre mot de passe'): array
    {
        return ['nom' => $nom, 'type' => 'motdepasse', 'label' => $label, 'requis' => true];
    }

    /** @return array<string, mixed> */
    public static function saisie(string $nom, string $label, string $attendu): array
    {
        return ['nom' => $nom, 'type' => 'texte', 'label' => $label, 'requis' => true, 'attendu' => $attendu];
    }

    /** @return array<string, mixed> */
    public static function comprends(string $nom = 'comprends'): array
    {
        return ['nom' => $nom, 'type' => 'case', 'label' => 'Je comprends les conséquences de cette action.', 'requis' => true];
    }

    /**
     * @param  iterable<int, array{0: string, 1: string}>  $options  paires (valeur, libellé)
     * @return array<string, mixed>
     */
    public static function choix(string $nom, string $label, iterable $options, bool $requis = true): array
    {
        $liste = [];
        foreach ($options as [$valeur, $libelle]) {
            $liste[] = ['valeur' => $valeur, 'libelle' => $libelle];
        }

        return ['nom' => $nom, 'type' => 'select', 'label' => $label, 'requis' => $requis, 'options' => $liste];
    }
}

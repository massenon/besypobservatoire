<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Les six rapports du legacy (EX-RAP-01 à 06). La clé sert d'onglet d'URL et de nom de rapport dans le journal d'export. */
enum TypeRapport: string
{
    case General = 'general';
    case MoisSexe = 'mois-sexe';
    case Pair = 'pair';
    case Violence = 'violence';
    case Categorie = 'categorie';
    case Service = 'service';

    public function libelle(): string
    {
        return match ($this) {
            self::General => 'Général',
            self::MoisSexe => 'Mois et sexe',
            self::Pair => 'Par pair',
            self::Violence => 'Types de violence',
            self::Categorie => 'Catégories',
            self::Service => 'Types de service',
        };
    }

    /** Fichier legacy dont le rapport reprend la définition (traçabilité de la parité). */
    public function legacy(): string
    {
        return match ($this) {
            self::General => 'rapport_general.php',
            self::MoisSexe => 'rapport.php',
            self::Pair => 'rapport_pair.php',
            self::Violence => 'rapport_type_violence.php',
            self::Categorie => 'rapport_category.php',
            self::Service => 'rapport_type_service.php',
        };
    }

    /** Filtres propres au rapport (en plus de la période). */
    public function accepte(string $filtre): bool
    {
        return match ($filtre) {
            'pair' => $this === self::Pair,
            'categorie' => $this === self::Violence,
            'violence' => $this === self::Categorie,
            default => true,
        };
    }
}

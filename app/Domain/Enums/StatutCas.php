<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Statuts d'un cas (RG-022, D-44). Les transitions sont définies dans `Domain/Rules/TransitionsStatutCas`.
 *
 * POUR CHANGER LA FINALITÉ D'UN STATUT : modifier UNIQUEMENT `finalite()` ci-dessous (un statut final = lecture seule, motif obligatoire
 * à l'entrée, réouverture réservée à un administrateur). Le code, les listes, les statistiques et la date de clôture (`cas.clos_le`,
 * « date d'entrée en statut final ») suivent ; aucune contrainte de base de données ne dépend de la finalité. La liste des statuts
 * est validée par l'utilisateur, à confirmer par l'observatoire (Q-11).
 */
enum StatutCas: string
{
    case Ouvert = 'ouvert';
    case EnAttente = 'en_attente';
    case EnCours = 'en_cours';
    case Transmis = 'transmis';
    case Oriente = 'oriente';
    case PerduDeVue = 'perdu_de_vue';
    case Abandonne = 'abandonne';
    case Clos = 'clos';

    public function libelle(): string
    {
        return match ($this) {
            self::Ouvert => 'Ouvert',
            self::EnAttente => 'En attente',
            self::EnCours => 'En cours',
            self::Transmis => 'Transmis',
            self::Oriente => 'Orienté',
            self::PerduDeVue => 'Perdu de vue',
            self::Abandonne => 'Abandonné',
            self::Clos => 'Clos',
        };
    }

    /** Libellé pluriel pour les onglets et indicateurs. */
    public function libellePluriel(): string
    {
        return match ($this) {
            self::Ouvert => 'Ouverts',
            self::EnAttente => 'En attente',
            self::EnCours => 'En cours',
            self::Transmis => 'Transmis',
            self::Oriente => 'Orientés',
            self::PerduDeVue => 'Perdus de vue',
            self::Abandonne => 'Abandonnés',
            self::Clos => 'Clos',
        };
    }

    /** Finalité du statut : le seul endroit à modifier pour la changer (voir la documentation de l'enum). */
    public function finalite(): FinaliteStatut
    {
        return match ($this) {
            self::PerduDeVue, self::Abandonne, self::Clos => FinaliteStatut::Final,
            default => FinaliteStatut::Intermediaire,
        };
    }

    public function estFinal(): bool
    {
        return $this->finalite() === FinaliteStatut::Final;
    }

    /** @return list<self> */
    public static function finaux(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s): bool => $s->estFinal()));
    }

    /** @return list<self> */
    public static function nonFinaux(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s): bool => ! $s->estFinal()));
    }

    /** @return list<string> */
    public static function valeursFinales(): array
    {
        return array_map(fn (self $s): string => $s->value, self::finaux());
    }

    /** @return list<string> */
    public static function valeursNonFinales(): array
    {
        return array_map(fn (self $s): string => $s->value, self::nonFinaux());
    }

    /** Pictogramme du badge (jamais seul : toujours accompagné du libellé). */
    public function icone(): string
    {
        return match ($this) {
            self::Ouvert => '○',
            self::EnAttente => '‖',
            self::EnCours => '◐',
            self::Transmis => '➜',
            self::Oriente => '↗',
            self::PerduDeVue => '…',
            self::Abandonne => '✕',
            self::Clos => '✓',
        };
    }

    /** Classe de badge Ganho (les quatre statuts d'origine gardent leur classe historique). */
    public function classeBadge(): string
    {
        return match ($this) {
            self::Ouvert, self::EnCours, self::Transmis, self::Clos => 'bp-badge-'.$this->value,
            default => 'bp-badge-cas-'.$this->value,
        };
    }

    /** Intitulé du bouton qui amène un cas à ce statut. */
    public function libelleAction(): string
    {
        return match ($this) {
            self::Ouvert => 'Rouvrir comme ouvert',
            self::EnAttente => 'Mettre en attente',
            self::EnCours => 'Passer en cours',
            self::Transmis => 'Marquer comme transmis',
            self::Oriente => 'Marquer comme orienté',
            self::PerduDeVue => 'Marquer comme perdu de vue',
            self::Abandonne => 'Marquer comme abandonné',
            self::Clos => 'Clore le cas',
        };
    }

    /** Explication affichée dans la fenêtre de confirmation. */
    public function descriptionAction(): string
    {
        return match ($this) {
            self::Ouvert => 'Le cas est ouvert.',
            self::EnAttente => 'Le cas est suspendu dans l\'attente d\'un élément extérieur. Il reste modifiable et vous pourrez le reprendre.',
            self::EnCours => 'Le cas passe « En cours » : l\'accompagnement a commencé ou reprend.',
            self::Transmis => 'Le cas est transmis à un autre service. Il reste consultable et recevra encore des suivis.',
            self::Oriente => 'La personne est orientée vers un autre service ou une autre structure. Le cas reste modifiable et vous pourrez le reprendre.',
            self::PerduDeVue => 'La personne ne répond plus malgré les relances. Le cas passe en lecture seule ; seul un administrateur pourra le rouvrir.',
            self::Abandonne => 'La personne refuse la poursuite de l\'accompagnement. Le cas passe en lecture seule ; seul un administrateur pourra le rouvrir.',
            self::Clos => 'Le cas ne pourra plus être modifié ni recevoir de suivi. Seul un administrateur pourra le rouvrir.',
        };
    }

    /** Intitulé du champ motif quand l'entrée dans ce statut en exige un. */
    public function libelleMotif(): string
    {
        return match ($this) {
            self::PerduDeVue => 'Motif (démarches de relance effectuées)',
            self::Abandonne => 'Motif (refus de la personne)',
            default => 'Motif de la clôture',
        };
    }
}

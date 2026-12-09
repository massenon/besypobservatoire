<?php

declare(strict_types=1);

namespace App\Services\Rapports;

use DateTimeImmutable;

/**
 * Filtres d'un rapport, déjà nettoyés : année (vide = toutes), mois (1 à 12), plage de dates (prioritaire sur année et mois),
 * pair (ULID, administrateur seulement), catégorie et type de violence (identifiants).
 */
final readonly class FiltresRapport
{
    public function __construct(
        public ?int $annee = null,
        public ?int $mois = null,
        public ?string $du = null,
        public ?string $au = null,
        public ?string $pair = null,
        public ?int $categorie = null,
        public ?int $violence = null,
    ) {}

    /** @param array<string, mixed> $brut */
    public static function depuis(array $brut): self
    {
        $entier = static fn (mixed $v, int $min, int $max): ?int => (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v >= $min && (int) $v <= $max ? (int) $v : null;
        $date = static function (mixed $v): ?string {
            if (! is_string($v) || $v === '') {
                return null;
            }
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);

            return $d !== false && $d->format('Y-m-d') === $v ? $v : null;
        };
        $pair = $brut['pair'] ?? null;

        return new self(
            annee: $entier($brut['annee'] ?? null, 2000, 2100),
            mois: $entier($brut['mois'] ?? null, 1, 12),
            du: $date($brut['du'] ?? null),
            au: $date($brut['au'] ?? null),
            pair: is_string($pair) && preg_match('/^[0-9A-Za-z]{26}$/', $pair) === 1 ? $pair : null,
            categorie: $entier($brut['categorie'] ?? null, 1, PHP_INT_MAX),
            violence: $entier($brut['violence'] ?? null, 1, PHP_INT_MAX),
        );
    }

    /** @return array{debut: ?string, fin: ?string} bornes INCLUSES au format Y-m-d (null = ouvert) */
    public function bornes(): array
    {
        if ($this->du !== null || $this->au !== null) {
            return ['debut' => $this->du, 'fin' => $this->au];
        }
        if ($this->annee === null) {
            return ['debut' => null, 'fin' => null];
        }
        if ($this->mois === null) {
            return ['debut' => sprintf('%04d-01-01', $this->annee), 'fin' => sprintf('%04d-12-31', $this->annee)];
        }
        $debut = new DateTimeImmutable(sprintf('%04d-%02d-01', $this->annee, $this->mois));

        return ['debut' => $debut->format('Y-m-d'), 'fin' => $debut->modify('last day of this month')->format('Y-m-d')];
    }

    public function libellePeriode(): string
    {
        ['debut' => $d, 'fin' => $f] = $this->bornes();
        $fmt = static fn (string $s): string => (new DateTimeImmutable($s))->format('d/m/Y');
        if ($d === null && $f === null) {
            return 'Toutes les périodes (date des faits)';
        }
        if ($d !== null && $f !== null) {
            return 'Du '.$fmt($d).' au '.$fmt($f).' (date des faits)';
        }

        return ($d !== null ? 'À partir du '.$fmt($d) : 'Jusqu\'au '.$fmt((string) $f)).' (date des faits)';
    }

    /** @return array<string, int|string> filtres non vides, pour le journal d'export (aucune donnée personnelle) */
    public function pourJournal(): array
    {
        return array_filter([
            'annee' => $this->annee, 'mois' => $this->mois, 'du' => $this->du, 'au' => $this->au,
            'pair' => $this->pair, 'categorie' => $this->categorie, 'violence' => $this->violence,
        ], static fn ($v) => $v !== null);
    }
}

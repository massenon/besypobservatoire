<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Source;

use RuntimeException;

/**
 * Lit un dump `mysqldump` (.sql ou .sql.gz) en PHP, sans jamais le restaurer dans une base : les données réelles et non
 * chiffrées ne transitent donc par aucun schéma intermédiaire. Seules les instructions CREATE TABLE et INSERT sont interprétées.
 */
final class SourceDumpSql implements SourceLegacy
{
    /** @var array<string, list<string>>|null */
    private ?array $schema = null;

    public function __construct(private readonly string $chemin)
    {
        if (! is_file($chemin) || ! is_readable($chemin)) {
            throw new RuntimeException('Le dump indiqué est introuvable ou illisible.');
        }
    }

    public function empreinte(): string
    {
        return (string) hash_file('sha256', $this->chemin);
    }

    public function colonnes(string $table): ?array
    {
        return $this->schema()[$table] ?? null;
    }

    public function lignes(string $table): iterable
    {
        $colonnes = $this->colonnes($table);
        if ($colonnes === null) {
            return;
        }
        $prefixe = '/^\s*INSERT\s+(?:IGNORE\s+)?INTO\s+`?'.preg_quote($table, '/').'`?\s*(\(([^)]*)\))?\s*VALUES\s*/i';

        foreach ($this->instructions() as $instruction) {
            if (! preg_match($prefixe, $instruction, $m)) {
                continue;
            }
            $noms = isset($m[2]) && $m[2] !== ''
                ? array_map(fn (string $c): string => trim($c, " `\t\n\r"), explode(',', $m[2]))
                : $colonnes;

            foreach (self::tuples(substr($instruction, strlen($m[0]))) as $valeurs) {
                yield array_combine($noms, array_pad(array_slice($valeurs, 0, count($noms)), count($noms), null));
            }
        }
    }

    /** @return array<string, list<string>> */
    private function schema(): array
    {
        if ($this->schema !== null) {
            return $this->schema;
        }
        $this->schema = [];
        foreach ($this->instructions() as $instruction) {
            if (! preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?\s*\(/i', $instruction, $m)) {
                continue;
            }
            $corps = substr($instruction, strlen($m[0]));
            $this->schema[$m[1]] = [];
            foreach (self::decouperVirgules($corps) as $element) {
                if (preg_match('/^\s*`([^`]+)`/', $element, $c)) {
                    $this->schema[$m[1]][] = $c[1];
                }
            }
        }

        return $this->schema;
    }

    /**
     * Découpe le fichier en instructions SQL (séparateur `;` hors chaînes et commentaires), en flux.
     *
     * @return iterable<int, string>
     */
    private function instructions(): iterable
    {
        $ressource = str_ends_with(strtolower($this->chemin), '.gz') ? gzopen($this->chemin, 'rb') : fopen($this->chemin, 'rb');
        if ($ressource === false) {
            throw new RuntimeException('Le dump ne peut pas être ouvert.');
        }
        $lire = str_ends_with(strtolower($this->chemin), '.gz') ? 'gzread' : 'fread';
        $ferme = str_ends_with(strtolower($this->chemin), '.gz') ? 'gzclose' : 'fclose';
        $eof = str_ends_with(strtolower($this->chemin), '.gz') ? 'gzeof' : 'feof';

        try {
            $courante = '';
            $guillemet = null; // ' " ou `
            $commentaireLigne = false;
            $commentaireBloc = false;
            $precedent = '';

            while (! $eof($ressource)) {
                $bloc = $lire($ressource, 65536);
                if ($bloc === false || $bloc === '') {
                    continue;
                }
                $n = strlen($bloc);
                for ($i = 0; $i < $n; $i++) {
                    $c = $bloc[$i];

                    if ($commentaireLigne) {
                        if ($c === "\n") {
                            $commentaireLigne = false;
                        }

                        continue;
                    }
                    if ($commentaireBloc) {
                        if ($precedent === '*' && $c === '/') {
                            $commentaireBloc = false;
                            $precedent = '';

                            continue;
                        }
                        $precedent = $c;

                        continue;
                    }
                    if ($guillemet !== null) {
                        $courante .= $c;
                        if ($c === '\\' && $guillemet !== '`') {
                            $courante .= $bloc[++$i] ?? '';

                            continue;
                        }
                        if ($c === $guillemet) {
                            $guillemet = null;
                        }

                        continue;
                    }
                    if ($c === '\'' || $c === '"' || $c === '`') {
                        $guillemet = $c;
                        $courante .= $c;

                        continue;
                    }
                    if ($c === '-' && ($bloc[$i + 1] ?? '') === '-' && ($courante === '' || str_ends_with($courante, "\n"))) {
                        $commentaireLigne = true;

                        continue;
                    }
                    if ($c === '#' && ($courante === '' || str_ends_with($courante, "\n"))) {
                        $commentaireLigne = true;

                        continue;
                    }
                    if ($c === '/' && ($bloc[$i + 1] ?? '') === '*') {
                        $commentaireBloc = true;
                        $precedent = '';
                        $i++;

                        continue;
                    }
                    if ($c === ';') {
                        if (trim($courante) !== '') {
                            yield $courante;
                        }
                        $courante = '';

                        continue;
                    }
                    $courante .= $c;
                }
            }
            if (trim($courante) !== '') {
                yield $courante;
            }
        } finally {
            $ferme($ressource);
        }
    }

    /**
     * @return iterable<int, list<mixed>> n-uplets d'une clause VALUES
     */
    private static function tuples(string $texte): iterable
    {
        $n = strlen($texte);
        $i = 0;
        while ($i < $n) {
            $i += strspn($texte, " \t\r\n,", $i);
            if ($i >= $n || $texte[$i] !== '(') {
                return;
            }
            $i++;
            $valeurs = [];
            while ($i < $n) {
                $i += strspn($texte, " \t\r\n", $i);
                $valeurs[] = self::valeur($texte, $i);
                $i += strspn($texte, " \t\r\n", $i);
                if (($texte[$i] ?? ')') === ',') {
                    $i++;

                    continue;
                }
                $i++; // parenthèse fermante
                break;
            }
            yield $valeurs;
        }
    }

    private static function valeur(string $texte, int &$i): mixed
    {
        $c = $texte[$i] ?? '';
        if ($c === '\'' || $c === '"') {
            return self::chaine($texte, $i);
        }
        if (stripos(substr($texte, $i, 8), '_binary') === 0) {
            $i += 7;
            $i += strspn($texte, " \t", $i);

            return self::valeur($texte, $i);
        }
        $debut = $i;
        $i += strcspn($texte, ',)', $i);
        $brut = trim(substr($texte, $debut, $i - $debut));

        return match (true) {
            strcasecmp($brut, 'NULL') === 0 => null,
            (bool) preg_match('/^-?\d+$/', $brut) => (int) $brut,
            (bool) preg_match('/^-?\d*\.\d+(e[+-]?\d+)?$/i', $brut) => (float) $brut,
            (bool) preg_match('/^0x[0-9a-f]+$/i', $brut) => (string) hex2bin(strlen($brut) % 2 === 0 ? substr($brut, 2) : '0'.substr($brut, 2)),
            default => $brut,
        };
    }

    private static function chaine(string $texte, int &$i): string
    {
        $guillemet = $texte[$i++];
        $resultat = '';
        $n = strlen($texte);
        while ($i < $n) {
            $pas = strcspn($texte, $guillemet.'\\', $i);
            $resultat .= substr($texte, $i, $pas);
            $i += $pas;
            $c = $texte[$i] ?? '';
            if ($c === '\\') {
                $suivant = $texte[$i + 1] ?? '';
                $resultat .= match ($suivant) {
                    'n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0", 'Z' => "\x1a", 'b' => "\x08",
                    default => $suivant,
                };
                $i += 2;

                continue;
            }
            if ($c === $guillemet) {
                if (($texte[$i + 1] ?? '') === $guillemet) {
                    $resultat .= $guillemet;
                    $i += 2;

                    continue;
                }
                $i++;

                return $resultat;
            }
        }

        return $resultat;
    }

    /** @return list<string> éléments de premier niveau séparés par des virgules (hors parenthèses et chaînes) */
    private static function decouperVirgules(string $texte): array
    {
        $elements = [];
        $profondeur = 0;
        $courant = '';
        $guillemet = null;
        $n = strlen($texte);
        for ($i = 0; $i < $n; $i++) {
            $c = $texte[$i];
            if ($guillemet !== null) {
                $courant .= $c;
                if ($c === '\\') {
                    $courant .= $texte[++$i] ?? '';
                } elseif ($c === $guillemet) {
                    $guillemet = null;
                }

                continue;
            }
            if ($c === '\'' || $c === '"' || $c === '`') {
                $guillemet = $c;
            } elseif ($c === '(') {
                $profondeur++;
            } elseif ($c === ')') {
                if ($profondeur === 0) {
                    break;
                }
                $profondeur--;
            } elseif ($c === ',' && $profondeur === 0) {
                $elements[] = $courant;
                $courant = '';

                continue;
            }
            $courant .= $c;
        }
        $elements[] = $courant;

        return $elements;
    }
}

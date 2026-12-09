<?php

declare(strict_types=1);

namespace App\Services\Rapports;

use App\Domain\Enums\Genre;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypeRapport;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use App\Services\Parametres\Parametres;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Requêtes des six rapports (EX-RAP-01 à 06, RG-033). Reprend les définitions du legacy avec l'année en plus du mois.
 *
 * - Périmètre : toujours `Cas::visiblePar` / `Victime::visiblePar` (un pair ne voit que ses cas, les mineurs exigent l'habilitation).
 * - Période : date des faits pour les cas (comme le filtre de la liste), date d'enregistrement pour les victimes, date du suivi pour les suivis.
 * - Cas supprimés (corbeille) : exclus. Aucune donnée chiffrée n'est lue : seuls des décomptes agrégés sortent d'ici.
 * - Confidentialité (RG-033, EX-RAP-08) : pour un non-administrateur, tout effectif de 1 à seuil-1 est masqué (valeur null) ;
 *   un seul effectif masqué dans une colonne additive entraîne le masquage complémentaire du plus petit effectif visible
 *   (sinon il se déduirait du total). Un zéro n'est pas masqué : il ne désigne personne.
 */
final class ServiceRapports
{
    public function __construct(private readonly Parametres $parametres) {}

    public function calculer(TypeRapport $type, User $acteur, FiltresRapport $filtres): TableauRapport
    {
        $seuil = max(2, $this->parametres->entier('export.seuil_confidentialite', 5) ?? 5);
        $masquer = ! $acteur->estAdmin();

        return match ($type) {
            TypeRapport::General => $this->general($acteur, $filtres, $seuil, $masquer),
            TypeRapport::MoisSexe => $this->moisSexe($acteur, $filtres, $seuil, $masquer),
            TypeRapport::Pair => $this->parPair($acteur, $filtres, $seuil, $masquer),
            TypeRapport::Violence => $this->repartition($type, $acteur, $filtres, $seuil, $masquer),
            TypeRapport::Categorie => $this->repartition($type, $acteur, $filtres, $seuil, $masquer),
            TypeRapport::Service => $this->repartition($type, $acteur, $filtres, $seuil, $masquer),
        };
    }

    // --- Général (rapport_general.php) -------------------------------------------------------------------------------------

    private function general(User $acteur, FiltresRapport $f, int $seuil, bool $masquer): TableauRapport
    {
        $bornes = $f->bornes();
        $victimes = $this->victimes($acteur, $bornes);
        $parGenre = (clone $victimes)->selectRaw('genre, count(*) as n')->groupBy('genre')->pluck('n', 'genre');
        $casTous = $this->cas($acteur, $bornes);
        $nonFinaux = StatutCas::valeursNonFinales();
        $suivis = DB::table('suivis_cas')->where('suivis_cas.masque', false)
            ->whereIn('suivis_cas.cas_id', $this->cas($acteur, $bornes, false)->select('cas.id'));
        $this->borner($suivis, 'suivis_cas.date_suivi', $bornes);

        $lignes = [
            ['Victimes enregistrées', (int) (clone $victimes)->count()],
            ...array_map(fn (Genre $g): array => ['   dont '.mb_strtolower($g->libelle()), (int) ($parGenre[$g->value] ?? 0)], Genre::cases()),
            ['Cas déclarés', (int) (clone $casTous)->count()],
            ['   dont en cours (statut non final)', (int) (clone $casTous)->whereIn('cas.statut', $nonFinaux)->count()],
            ['   dont terminés (statut final)', (int) (clone $casTous)->whereNotIn('cas.statut', $nonFinaux)->count()],
            ['Suivis réalisés', (int) $suivis->count()],
        ];
        if ($acteur->estAdmin()) {
            $lignes[] = ['Pairs éducateurs actifs', User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->count()];
        }
        // Masquage : chaque indicateur est indépendant (pas de total) ; seuls les effectifs de 1 à seuil-1 sont masqués.
        $sortie = [];
        foreach ($lignes as [$libelle, $n]) {
            $sortie[] = ['libelle' => $libelle, 'valeurs' => [$masquer && $n > 0 && $n < $seuil ? null : $n]];
        }

        return new TableauRapport(
            titre: 'Rapport général', legende: 'Indicateurs généraux sur la période choisie.', colonnes: ['Indicateur', 'Effectif'],
            lignes: $sortie, totaux: [], serie: [], libelleSerie: 'Effectif', seuilMasquage: $seuil, masque: $masquer,
            notes: ['Les victimes sont comptées à leur date d\'enregistrement, les cas à la date des faits, les suivis à la date du suivi.'],
        );
    }

    // --- Mois et sexe (rapport.php) ----------------------------------------------------------------------------------------

    private function moisSexe(User $acteur, FiltresRapport $f, int $seuil, bool $masquer): TableauRapport
    {
        $bornes = $f->bornes();
        $mois = self::exprMois();
        $base = $this->cas($acteur, $bornes)->join('victimes', 'victimes.id', '=', 'cas.victime_id');
        $brut = (clone $base)->selectRaw("$mois as m, victimes.genre as g, count(*) as n")->groupBy('m', 'g')->get();
        $victimes = (clone $base)->selectRaw("$mois as m, count(distinct cas.victime_id) as n")->groupBy('m')->pluck('n', 'm');

        $table = [];
        foreach ($brut as $r) {
            $table[(string) $r->m][(string) $r->g] = (int) $r->n;
        }
        $liste = $this->moisDe($bornes, array_keys($table));
        $genres = array_map(fn (Genre $g): string => $g->value, Genre::cases());
        $lignes = [];
        foreach ($liste as $m) {
            $valeurs = [];
            foreach ($genres as $g) {
                $valeurs[] = $table[$m][$g] ?? 0;
            }
            $valeurs[] = array_sum($valeurs);
            $valeurs[] = (int) ($victimes[$m] ?? 0);
            $lignes[] = ['libelle' => $m, 'valeurs' => $valeurs];
        }
        $totaux = [];
        for ($i = 0; $i < count($genres) + 1; $i++) {
            $totaux[] = array_sum(array_column(array_column($lignes, 'valeurs'), $i));
        }
        $totaux[] = (int) (clone $base)->distinct()->count('cas.victime_id'); // victimes distinctes sur la période, non additif
        $colonnes = ['Mois', ...array_map(fn (Genre $g): string => $g->libelle(), Genre::cases()), 'Total des cas', 'Victimes distinctes'];
        $lignes = array_map(fn (array $l): array => ['libelle' => self::libelleMois($l['libelle']), 'valeurs' => $l['valeurs']], $lignes);

        return $this->finaliser(
            'Rapport par mois et par sexe', 'Cas par mois (année comprise) et par genre de la personne ; victimes distinctes par mois.',
            $colonnes, $lignes, $totaux, serieColonne: count($genres), libelleSerie: 'Total des cas', seuil: $seuil, masquer: $masquer,
            additives: array_fill(0, count($genres) + 1, true) + [count($genres) + 1 => false],
            notes: ['Le legacy regroupait les mois de toutes les années ; ici chaque mois porte son année.'],
        );
    }

    // --- Par pair (rapport_pair.php) -----------------------------------------------------------------------------------------

    private function parPair(User $acteur, FiltresRapport $f, int $seuil, bool $masquer): TableauRapport
    {
        $bornes = $f->bornes();
        $nonFinaux = StatutCas::valeursNonFinales();
        $cas = $this->cas($acteur, $bornes)
            ->selectRaw('cas.pair_responsable_id as pid, count(*) as n, sum(case when cas.statut in ('.implode(',', array_fill(0, count($nonFinaux), '?')).') then 0 else 1 end) as fin', $nonFinaux)
            ->groupBy('pid')->get()->keyBy('pid');
        $vic = $this->victimes($acteur, $bornes)->selectRaw('pair_referent_id as pid, count(*) as n')->groupBy('pid')->pluck('n', 'pid');

        $pairs = User::query()->pairs()->orderBy('nom')->orderBy('prenom')->limit(500);
        if (! $acteur->estAdmin()) {
            $pairs->whereKey($acteur->id);
        } elseif ($f->pair !== null) {
            $pairs->where('ulid', $f->pair);
        }
        $lignes = [];
        foreach ($pairs->get(['id', 'prenom', 'nom']) as $p) {
            $c = $cas->get($p->id);
            $lignes[] = ['libelle' => $p->nomComplet(), 'valeurs' => [(int) ($vic[$p->id] ?? 0), (int) ($c->n ?? 0), (int) ($c->fin ?? 0)]];
        }
        $totaux = [];
        for ($i = 0; $i < 3; $i++) {
            $totaux[] = array_sum(array_column(array_column($lignes, 'valeurs'), $i));
        }

        return $this->finaliser(
            'Rapport par pair éducateur', 'Victimes enregistrées (pair référent) et cas (pair responsable) par pair.',
            ['Pair éducateur', 'Victimes enregistrées', 'Cas', 'Dont terminés'], $lignes, $totaux, serieColonne: 1, libelleSerie: 'Cas',
            seuil: $seuil, masquer: $masquer, additives: [true, true, true],
            notes: ['Un cas réattribué compte pour son pair responsable actuel.'],
        );
    }

    // --- Violence / catégorie / service ------------------------------------------------------------------------------------

    private function repartition(TypeRapport $type, User $acteur, FiltresRapport $f, int $seuil, bool $masquer): TableauRapport
    {
        $bornes = $f->bornes();
        $base = $this->cas($acteur, $bornes);
        [$titre, $legende, $colLibelle] = match ($type) {
            TypeRapport::Violence => ['Rapport par type de violence', 'Répartition des cas par type de violence.', 'Type de violence'],
            TypeRapport::Categorie => ['Rapport par catégorie', 'Répartition des cas par catégorie.', 'Catégorie'],
            default => ['Rapport par type de service', 'Répartition des cas par type de service rendu.', 'Type de service'],
        };
        if ($type === TypeRapport::Violence && $f->categorie !== null) {
            $base->where('cas.categorie_id', $f->categorie);
        }
        if ($type === TypeRapport::Categorie && $f->violence !== null) {
            $base->where('cas.type_violence_id', $f->violence);
        }
        $notes = [];
        if ($type === TypeRapport::Service) {
            $base->join('cas_types_service', 'cas_types_service.cas_id', '=', 'cas.id');
            $col = 'cas_types_service.type_service_id';
            $notes[] = 'Un cas peut recevoir plusieurs services : la somme des lignes peut dépasser le nombre de cas (le total compte chaque cas une fois).';
            $total = (int) (clone $base)->distinct()->count('cas.id');
            $comptes = (clone $base)->selectRaw("$col as k, count(distinct cas.id) as n")->groupBy('k')->pluck('n', 'k');
            $ref = TypeService::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle', 'actif']);
        } else {
            $col = $type === TypeRapport::Violence ? 'cas.type_violence_id' : 'cas.categorie_id';
            $comptes = (clone $base)->selectRaw("$col as k, count(*) as n")->groupBy('k')->pluck('n', 'k');
            $total = (int) $comptes->sum();
            $ref = ($type === TypeRapport::Violence ? TypeViolence::query() : CategorieCas::query())->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle', 'actif']);
        }
        $lignes = [];
        foreach ($ref as $r) {
            $n = (int) ($comptes[$r->id] ?? 0);
            if ($n === 0 && ! $r->actif) {
                continue; // une entrée désactivée sans cas n'apporte rien
            }
            $lignes[] = ['libelle' => $r->libelle, 'valeurs' => [$n]];
        }

        return $this->finaliser(
            $titre, $legende, [$colLibelle, 'Cas', 'Part des cas'], $lignes, [$total], serieColonne: 0, libelleSerie: 'Cas',
            seuil: $seuil, masquer: $masquer, additives: [$type !== TypeRapport::Service], parts: true, notes: $notes,
        );
    }

    // --- Confidentialité et mise en forme ----------------------------------------------------------------------------------

    /**
     * @param  list<string>  $colonnes
     * @param  list<array{libelle: string, valeurs: array<int, int|float|null>}>  $lignes
     * @param  array<int, int|float|null>  $totaux
     * @param  array<int, bool>  $additives  colonne de données => la somme des lignes donne le total (masquage complémentaire)
     * @param  list<string>  $notes
     */
    private function finaliser(string $titre, string $legende, array $colonnes, array $lignes, array $totaux, int $serieColonne, string $libelleSerie, int $seuil, bool $masquer, array $additives, bool $parts = false, array $notes = []): TableauRapport
    {
        $brutTotal = $totaux[0] ?? 0;
        $libelles = array_column($lignes, 'libelle');
        /** @var array<int, array<int, int|float|null>> $m matrice des valeurs, une ligne par ligne du rapport */
        $m = array_column($lignes, 'valeurs');
        if ($masquer) {
            foreach ($additives as $j => $additive) {
                $indices = [];
                foreach ($m as $i => $valeurs) {
                    $v = $valeurs[$j] ?? 0;
                    if ($v > 0 && $v < $seuil) {
                        $indices[] = $i;
                    }
                }
                if (count($indices) === 1 && $additive && ($totaux[$j] ?? 0) >= $seuil) {
                    // Masquage complémentaire : le plus petit effectif visible non nul (sinon il se déduit du total).
                    $candidat = null;
                    foreach ($m as $i => $valeurs) {
                        $v = $valeurs[$j] ?? 0;
                        if ($i !== $indices[0] && $v >= $seuil && ($candidat === null || $v < ($m[$candidat][$j] ?? 0))) {
                            $candidat = $i;
                        }
                    }
                    if ($candidat !== null) {
                        $indices[] = $candidat;
                    } else {
                        $totaux[$j] = null; // aucun voisin à masquer : le total est masqué
                    }
                }
                foreach ($indices as $i) {
                    $m[$i][$j] = null;
                }
                if (isset($totaux[$j]) && $totaux[$j] > 0 && $totaux[$j] < $seuil) {
                    $totaux[$j] = null;
                }
            }
            // Colonnes non additives (victimes distinctes) : masquage simple.
            foreach ($m as $i => $valeurs) {
                foreach ($valeurs as $j => $v) {
                    if (($additives[$j] ?? false) === false && $v !== null && $v > 0 && $v < $seuil) {
                        $m[$i][$j] = null;
                    }
                }
            }
            foreach ($totaux as $j => $v) {
                if (($additives[$j] ?? false) === false && $v !== null && $v > 0 && $v < $seuil) {
                    $totaux[$j] = null;
                }
            }
        }
        if ($parts) {
            foreach ($m as $i => $valeurs) {
                $v = $valeurs[0] ?? null;
                $m[$i][] = $v === null || $brutTotal <= 0 ? null : $v * 100 / $brutTotal;
            }
            $totaux[] = ($totaux[0] ?? null) === null || $brutTotal <= 0 ? null : 100.0;
        }
        $sortie = [];
        $serie = [];
        foreach ($libelles as $i => $libelle) {
            $sortie[] = ['libelle' => $libelle, 'valeurs' => $m[$i]];
            $serie[] = $m[$i][$serieColonne] ?? null;
        }
        if ($masquer) {
            $notes[] = 'Pour protéger les personnes, les effectifs inférieurs au seuil de '.$seuil.' sont masqués (« < '.$seuil.' »).';
        }

        return new TableauRapport($titre, $legende, $colonnes, $sortie, $totaux, $serie, $libelleSerie, $seuil, $masquer, $notes);
    }

    // --- Requêtes de base --------------------------------------------------------------------------------------------------

    /**
     * Cas visibles par l'acteur, non supprimés, sur la période ; requête de base (`toBase`) pour les agrégats.
     *
     * @param  array{debut: ?string, fin: ?string}  $bornes
     */
    private function cas(User $acteur, array $bornes, bool $borner = true): QueryBuilder
    {
        /** @var Builder<Cas> $q */
        $q = Cas::query()->visiblePar($acteur);
        $base = $q->toBase();
        if ($borner) {
            $this->borner($base, 'cas.date_faits', $bornes);
        }

        return $base;
    }

    /**
     * @param  array{debut: ?string, fin: ?string}  $bornes
     */
    private function victimes(User $acteur, array $bornes): QueryBuilder
    {
        /** @var Builder<Victime> $q */
        $q = Victime::query()->visiblePar($acteur);
        $base = $q->toBase();
        if ($bornes['debut'] !== null) {
            $base->where('victimes.created_at', '>=', $bornes['debut'].' 00:00:00');
        }
        if ($bornes['fin'] !== null) {
            $base->where('victimes.created_at', '<', (new DateTimeImmutable($bornes['fin']))->modify('+1 day')->format('Y-m-d').' 00:00:00');
        }

        return $base;
    }

    /** @param array{debut: ?string, fin: ?string} $bornes */
    private function borner(QueryBuilder $q, string $colonne, array $bornes): void
    {
        if ($bornes['debut'] !== null) {
            $q->whereDate($colonne, '>=', $bornes['debut']);
        }
        if ($bornes['fin'] !== null) {
            $q->whereDate($colonne, '<=', $bornes['fin']);
        }
    }

    /** Année du plus ancien cas visible par l'acteur (année en cours s'il n'y en a pas) : bornes de la liste d'années. */
    public function premiereAnnee(User $acteur): int
    {
        $date = Cas::query()->visiblePar($acteur)->min('date_faits');

        return is_string($date) && strlen($date) >= 4 ? (int) substr($date, 0, 4) : (int) now()->year;
    }

    /**
     * Expression « AAAA-MM » portable (MySQL en production, SQLite en test).
     *
     * @return literal-string
     */
    public static function exprMois(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', cas.date_faits)" : "date_format(cas.date_faits, '%Y-%m')";
    }

    /**
     * Mois affichés : tous ceux de la période si elle est bornée (zéros compris, 120 au plus), sinon ceux qui ont des cas.
     *
     * @param  array{debut: ?string, fin: ?string}  $bornes
     * @param  list<string>  $presents
     * @return list<string>
     */
    private function moisDe(array $bornes, array $presents): array
    {
        sort($presents);
        if ($bornes['debut'] === null || $bornes['fin'] === null) {
            return $presents;
        }
        $mois = [];
        $c = (new DateTimeImmutable($bornes['debut']))->modify('first day of this month');
        $fin = new DateTimeImmutable($bornes['fin']);
        while ($c <= $fin && count($mois) < 120) {
            $mois[] = $c->format('Y-m');
            $c = $c->modify('+1 month');
        }

        return $mois;
    }

    private static function libelleMois(string $m): string
    {
        $noms = ['01' => 'janvier', '02' => 'février', '03' => 'mars', '04' => 'avril', '05' => 'mai', '06' => 'juin', '07' => 'juillet', '08' => 'août', '09' => 'septembre', '10' => 'octobre', '11' => 'novembre', '12' => 'décembre'];

        return ($noms[substr($m, 5, 2)] ?? substr($m, 5, 2)).' '.substr($m, 0, 4);
    }
}

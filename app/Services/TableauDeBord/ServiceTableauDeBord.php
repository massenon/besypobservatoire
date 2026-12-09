<?php

declare(strict_types=1);

namespace App\Services\TableauDeBord;

use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutDroit;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\Cas;
use App\Models\DemandeAcces;
use App\Models\DemandeDroit;
use App\Models\SuiviCas;
use App\Models\User;
use App\Models\Victime;
use App\Services\Messagerie\CompteursNavigation;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs du tableau de bord (EX-DSH-01 à 04). RÈGLE : chaque compteur est calculé avec le MÊME périmètre que la liste vers laquelle
 * il renvoie (`Cas::visiblePar`, `Victime::visiblePar`, mêmes statuts, même définition de « sans suivi »), donc la valeur affichée est celle
 * de la liste ouverte au clic. Requêtes agrégées uniquement : aucune donnée chiffrée n'est lue, le coût ne dépend pas du nombre de cas.
 * Aucun cache (D-62) : voir DECISIONS.md pour les mesures.
 */
final class ServiceTableauDeBord
{
    public const MOIS_GRAPHIQUE = 12;

    private const LIGNES = 5;

    public function __construct(private readonly CompteursNavigation $compteurs) {}

    /** Seuil « sans suivi » : réglage des rappels, ramené à une valeur que la liste des cas sait filtrer (lien identique au compteur). */
    public function seuilRelanceJours(): int
    {
        $jours = (int) config('besypo.notifications.rappel_cas_jours', 30);

        return in_array((string) $jours, Cas::SANS_SUIVI_JOURS, true) ? $jours : 30;
    }

    public function calculer(User $acteur): Indicateurs
    {
        $admin = $acteur->estAdmin();
        $maintenant = new DateTimeImmutable;
        $seuil = $this->seuilRelanceJours();
        $debutMois = $maintenant->modify('first day of this month')->format('Y-m-d 00:00:00');

        // Cas par statut + clos du mois : une seule requête.
        $lignes = Cas::query()->visiblePar($acteur)->toBase()
            ->selectRaw('statut, count(*) as n, sum(case when clos_le >= ? then 1 else 0 end) as ce_mois', [$debutMois])
            ->groupBy('statut')->get();
        $parStatut = [];
        foreach (StatutCas::cases() as $s) {
            $parStatut[$s->value] = 0;
        }
        $closCeMois = 0;
        foreach ($lignes as $l) {
            $parStatut[(string) $l->statut] = (int) $l->n;
            if ((string) $l->statut === StatutCas::Clos->value) {
                $closCeMois = (int) $l->ce_mois;
            }
        }

        $relance = fn (): Builder => Cas::query()->visiblePar($acteur)->sansActiviteDepuis($seuil);
        $aRelancerTotal = $relance()->count();
        $casARelancer = $relance()->orderByRaw('coalesce(derniere_activite_le, ouvert_le)')->orderBy('id')->limit(self::LIGNES)
            ->get(['id', 'ulid', 'numero', 'statut', 'ouvert_le', 'derniere_activite_le'])
            ->map(fn (Cas $c): array => [
                'ulid' => $c->ulid, 'numero' => $c->numero, 'statut' => $c->statut->value,
                'jours' => (int) ($c->derniere_activite_le ?? $c->ouvert_le)->diffInDays($maintenant, true),
            ])->values()->all();

        $derniersCas = Cas::query()->visiblePar($acteur)->with('categorie:id,libelle')
            ->orderByDesc('ouvert_le')->orderByDesc('id')->limit(self::LIGNES)
            ->get(['id', 'ulid', 'numero', 'statut', 'categorie_id', 'ouvert_le'])
            ->map(fn (Cas $c): array => [
                'ulid' => $c->ulid, 'numero' => $c->numero, 'statut' => $c->statut->value,
                'categorie' => $c->categorie->libelle, 'date' => $c->ouvert_le->format('d/m/Y'),
            ])->values()->all();

        $suivisCeMois = 0;
        $derniersSuivis = [];
        if (! $admin) {
            // `whereHas` (sous-requête corrélée sur la clé primaire) plutôt que `whereIn` : le parcours de l'index sur la date s'arrête
            // dès que cinq suivis du périmètre sont trouvés (mesuré : 550 ms -> moins de 100 ms sur 150 000 suivis).
            $suivisCeMois = SuiviCas::query()->where('masque', false)->whereHas('cas', fn (Builder $q) => $q->visiblePar($acteur))
                ->where('date_suivi', '>=', substr($debutMois, 0, 10))->count();
            $derniersSuivis = SuiviCas::query()->where('masque', false)->whereHas('cas', fn (Builder $q) => $q->visiblePar($acteur))
                ->with(['cas:id,ulid,numero', 'auteur:id,prenom,nom'])->orderByDesc('date_suivi')->orderByDesc('id')->limit(self::LIGNES)
                ->get(['id', 'cas_id', 'auteur_id', 'date_suivi'])
                ->map(fn (SuiviCas $s): array => [
                    'ulid' => $s->cas->ulid, 'numero' => $s->cas->numero, 'date' => $s->date_suivi->format('d/m/Y'),
                    'auteur' => $s->auteur === null ? 'Compte supprimé' : $s->auteur->nomComplet(),
                ])->values()->all();
        }

        $pairsActifs = 0;
        $demandes = 0;
        $echues = 0;
        $proches = 0;
        $sansDf = 0;
        $nomsSansDf = [];
        $mois = null;
        if ($admin) {
            $pairsActifs = User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->count();
            $demandes = DemandeAcces::enAttente()->count();
            $enCours = array_map(fn (StatutDroit $s): string => $s->value, [StatutDroit::Recue, StatutDroit::EnCours]);
            $aujourdhui = $maintenant->format('Y-m-d');
            $droits = DemandeDroit::query()->whereIn('statut', $enCours)->toBase()
                ->selectRaw('sum(case when echeance_le < ? then 1 else 0 end) as echues, sum(case when echeance_le >= ? and echeance_le <= ? then 1 else 0 end) as proches', [$aujourdhui, $aujourdhui, $maintenant->modify('+7 days')->format('Y-m-d')])->first();
            $echues = (int) ($droits->echues ?? 0);
            $proches = (int) ($droits->proches ?? 0);
            $admins = User::query()->role([RoleUtilisateur::Admin->value, RoleUtilisateur::SuperAdmin->value])
                ->where('statut', StatutUtilisateur::Actif->value)
                ->where(fn (Builder $q) => $q->whereNull('two_factor_secret')->orWhereNull('two_factor_confirmed_at'));
            $sansDf = (clone $admins)->count();
            if ($sansDf > 0 && $acteur->hasRole(RoleUtilisateur::SuperAdmin->value)) {
                $nomsSansDf = $admins->orderBy('nom')->orderBy('prenom')->limit(20)->get(['prenom', 'nom'])->map(fn (User $u): string => $u->nomComplet())->values()->all();
            }
            $mois = $this->casParMois($acteur, $maintenant);
        }

        return new Indicateurs(
            zone: $admin ? 'admin' : 'pair',
            victimes: Victime::query()->visiblePar($acteur)->count(),
            parStatut: $parStatut,
            closCeMois: $closCeMois,
            aRelancerTotal: $aRelancerTotal,
            seuilRelanceJours: $seuil,
            casARelancer: $casARelancer,
            derniersCas: $derniersCas,
            suivisCeMois: $suivisCeMois,
            derniersSuivis: $derniersSuivis,
            pairsActifs: $pairsActifs,
            demandesEnAttente: $demandes,
            demandesDroitsEchues: $echues,
            demandesDroitsProches: $proches,
            adminsSansDoubleFacteur: $sansDf,
            adminsSansDoubleFacteurNoms: $nomsSansDf,
            mois: $mois,
            messagesNonLus: $acteur->can('chat.voir') ? $this->compteurs->messagesNonLus($acteur) : 0,
            calculeLe: $maintenant,
        );
    }

    /**
     * Cas déclarés par mois sur les 12 derniers mois (mois courant compris), à la DATE DES FAITS comme les rapports (D-58) ;
     * les mois sans cas figurent avec zéro. Administrateur seulement (pas de comparaison, ni de petits effectifs, côté pair).
     *
     * @return array{libelles: list<string>, valeurs: list<int>, serie: string}
     */
    private function casParMois(User $acteur, DateTimeImmutable $maintenant): array
    {
        $debut = $maintenant->modify('first day of this month')->modify('-'.(self::MOIS_GRAPHIQUE - 1).' months');
        $expression = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', date_faits)" : "date_format(date_faits, '%Y-%m')";
        $comptes = Cas::query()->visiblePar($acteur)->toBase()->where('date_faits', '>=', $debut->format('Y-m-d'))
            ->selectRaw($expression.' as mois, count(*) as n')->groupBy('mois')->pluck('n', 'mois');
        $noms = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        $libelles = [];
        $valeurs = [];
        for ($i = 0; $i < self::MOIS_GRAPHIQUE; $i++) {
            $m = $debut->modify('+'.$i.' months');
            $libelles[] = $noms[(int) $m->format('n') - 1].' '.$m->format('Y');
            $valeurs[] = (int) ($comptes[$m->format('Y-m')] ?? 0);
        }

        return ['libelles' => $libelles, 'valeurs' => $valeurs, 'serie' => 'Cas déclarés'];
    }
}

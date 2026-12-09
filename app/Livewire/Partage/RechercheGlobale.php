<?php

declare(strict_types=1);

namespace App\Livewire\Partage;

use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/**
 * EX-DSH-05 : recherche globale (raccourci « / »). Trois familles de résultats, chacune limitée au PÉRIMÈTRE de l'utilisateur
 * (`Cas::visiblePar`, `Victime::visiblePar`, pairs pour les administrateurs seulement) et à l'habilitation du module.
 * Seules des colonnes non chiffrées sont interrogées : numéro de cas, code et ville de la personne, nom EXACT d'une personne (empreinte),
 * nom, prénom ou e-mail d'un pair. Aucun terme saisi n'est journalisé ni conservé ; 60 recherches par minute et par utilisateur.
 */
class RechercheGlobale extends Component
{
    public const PAR_FAMILLE = 5;

    public const MIN = 2;

    public string $q = '';

    public function updatedQ(): void
    {
        $this->q = mb_substr(trim((string) preg_replace('/\s+/', ' ', $this->q)), 0, 60);
    }

    public function render(): View
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 403);
        $terme = mb_substr(trim((string) preg_replace('/\s+/', ' ', $this->q)), 0, 60);
        $zone = $acteur->estAdmin() ? 'admin' : 'pair';
        $etat = 'attente';
        $cas = [];
        $victimes = [];
        $pairs = [];
        $plus = ['cas' => false, 'victimes' => false, 'pairs' => false];

        if (mb_strlen($terme) >= self::MIN) {
            $cle = 'recherche-globale:'.$acteur->id;
            if (RateLimiter::tooManyAttempts($cle, 60)) {
                $etat = 'limite';
            } else {
                RateLimiter::hit($cle, 60);
                $etat = 'resultats';
                $motif = '%'.addcslashes($terme, '%_\\').'%';

                if ($acteur->can('cas.voir') && $acteur->can('cas.consulter')) {
                    $liste = Cas::query()->visiblePar($acteur)->with('victime:id,code')
                        ->where(fn (Builder $w) => $w->where('numero', 'like', $motif)->orWhereHas('victime', fn (Builder $v) => $v->where('code', 'like', $motif)))
                        ->orderByDesc('ouvert_le')->orderByDesc('id')->limit(self::PAR_FAMILLE + 1)->get(['id', 'ulid', 'numero', 'statut', 'victime_id']);
                    $plus['cas'] = $liste->count() > self::PAR_FAMILLE;
                    $cas = $liste->take(self::PAR_FAMILLE)->map(fn (Cas $c): array => [
                        'url' => route($zone.'.cas.show', $c->ulid), 'titre' => $c->numero, 'detail' => $c->victime->code.' · '.$c->statut->libelle(),
                    ])->all();
                }
                if ($acteur->can('victimes.voir') && $acteur->can('victimes.consulter')) {
                    $liste = Victime::query()->visiblePar($acteur)->rechercher($terme)->orderByDesc('id')->limit(self::PAR_FAMILLE + 1)->get(['id', 'ulid', 'code', 'ville']);
                    $plus['victimes'] = $liste->count() > self::PAR_FAMILLE;
                    $victimes = $liste->take(self::PAR_FAMILLE)->map(fn (Victime $v): array => [
                        'url' => route($zone.'.victimes.show', $v->ulid), 'titre' => $v->code, 'detail' => $v->ville ?? 'Ville non renseignée',
                    ])->all();
                }
                if ($acteur->can('pairs.voir') && $acteur->can('pairs.consulter')) {
                    $requete = User::query()->pairs();
                    foreach (explode(' ', $terme) as $mot) {
                        $m = '%'.addcslashes($mot, '%_\\').'%';
                        $requete->where(fn (Builder $w) => $w->where('prenom', 'like', $m)->orWhere('nom', 'like', $m)->orWhere('email', 'like', $m));
                    }
                    $liste = $requete->orderBy('nom')->orderBy('prenom')->limit(self::PAR_FAMILLE + 1)->get(['id', 'ulid', 'prenom', 'nom', 'ville']);
                    $plus['pairs'] = $liste->count() > self::PAR_FAMILLE;
                    $pairs = $liste->take(self::PAR_FAMILLE)->map(fn (User $p): array => [
                        'url' => route('admin.pairs.show', $p->ulid), 'titre' => $p->nomComplet(), 'detail' => $p->ville ?? 'Ville non renseignée',
                    ])->all();
                }
            }
        }

        return view('livewire.partage.recherche-globale', [
            'etat' => $etat, 'terme' => $terme, 'zone' => $zone,
            'familles' => array_filter([
                ['cle' => 'cas', 'titre' => 'Cas', 'lignes' => $cas, 'plus' => $plus['cas'], 'tout' => $acteur->can('cas.voir') ? route($zone.'.cas.index', ['q' => $terme]) : null],
                ['cle' => 'victimes', 'titre' => 'Personnes accompagnées', 'lignes' => $victimes, 'plus' => $plus['victimes'], 'tout' => $acteur->can('victimes.voir') ? route($zone.'.victimes.index', ['q' => $terme]) : null],
                ['cle' => 'pairs', 'titre' => 'Pairs éducateurs', 'lignes' => $pairs, 'plus' => $plus['pairs'], 'tout' => $acteur->can('pairs.voir') ? route('admin.pairs.index', ['q' => $terme]) : null],
            ], fn (array $f): bool => $f['lignes'] !== [] || $f['plus']),
            'peutChercher' => $acteur->can('cas.voir') || $acteur->can('victimes.voir') || $acteur->can('pairs.voir'),
        ]);
    }
}

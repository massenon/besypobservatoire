<?php

declare(strict_types=1);

namespace App\Actions\Rapports;

use App\Domain\Enums\FormatExport;
use App\Domain\Exceptions\ExportRefuse;
use App\Models\Export;
use App\Models\User;
use App\Services\Exports\EcrivainExport;
use App\Services\Exports\SourceExport;
use App\Services\Fichiers\FichiersPrives;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Produit un export côté serveur (RG-034) : permission vérifiée par l'appelant (Livewire + Gate), mot de passe CONFIRMÉ ici, 6 exports
 * par minute, fichier sur le disque privé (jamais sous le webroot) nommé par un ULID, expirant sous 24 h et supprimé après son unique
 * téléchargement. L'export est journalisé : qui, quoi, filtres, nombre de lignes, format ; jamais le contenu.
 */
final class CreerExport
{
    public const VALIDITE_HEURES = 24;

    public function __construct(private readonly EcrivainExport $ecrivain) {}

    public function handle(User $acteur, SourceExport $source, FormatExport $format, string $motDePasse): Export
    {
        $cleLimite = 'export:'.$acteur->id;
        $cleMdp = 'export-mdp:'.$acteur->id;
        if (RateLimiter::tooManyAttempts($cleMdp, 5)) {
            throw ExportRefuse::verrou();
        }
        if (! Hash::check($motDePasse, (string) $acteur->password)) {
            RateLimiter::hit($cleMdp, 900);
            Journal::securite('export.mot_de_passe_echec', $acteur, ['export' => $source->code()]);
            throw ExportRefuse::motDePasse();
        }
        RateLimiter::clear($cleMdp);
        if (! in_array($format, $source->formats(), true)) {
            throw ExportRefuse::format();
        }
        if (RateLimiter::tooManyAttempts($cleLimite, 6)) {
            throw ExportRefuse::trop();
        }
        RateLimiter::hit($cleLimite, 60);

        $ulid = (string) Str::ulid();
        $relatif = 'exports/'.$ulid.'.'.$format->value;
        $disque = Storage::disk(FichiersPrives::DISQUE);
        $disque->makeDirectory('exports');
        try {
            $lignes = $this->ecrivain->ecrire($source, $format, $disque->path($relatif));
        } catch (ExportRefuse $e) {
            $disque->delete($relatif);
            throw $e;
        } catch (Throwable $e) {
            $disque->delete($relatif);
            report($e);
            throw ExportRefuse::echec();
        }

        $export = new Export;
        $export->forceFill([
            'ulid' => $ulid, 'user_id' => $acteur->id, 'rapport' => $source->code(), 'format' => $format,
            'filtres' => $source->filtres(), 'lignes' => $lignes, 'chemin' => $relatif,
            'expire_le' => now()->addHours(self::VALIDITE_HEURES),
        ])->save();

        Journal::gestion('export', 'export.cree', $acteur, $export, [
            'rapport' => $source->code(), 'format' => $format->value, 'lignes' => $lignes, 'filtres' => $source->filtres(),
        ]);

        return $export;
    }
}

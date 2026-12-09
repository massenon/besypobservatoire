<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Rapports\CreerExport;
use App\Domain\Enums\FormatExport;
use App\Domain\Exceptions\ExportRefuse;
use App\Models\User;
use App\Services\Exports\SourceExport;
use App\Support\Confirmation;
use Illuminate\Support\Facades\URL as Adresses;

/**
 * Export d'une liste (cas, personnes, pairs) : permission du module ET `exports.exporter`, format et mot de passe confirmés dans une
 * fenêtre SweetAlert2, fichier produit côté serveur puis téléchargé par URL signée à usage unique (voir CreerExport).
 */
trait AvecExportListe
{
    abstract protected function permissionExport(): string;

    abstract protected function sourceExport(User $acteur, bool $sensibles): SourceExport;

    /** @return array<string, mixed> configuration de `<x-ui.confirm-btn>` */
    protected function configExport(User $acteur): array
    {
        $champs = [
            Confirmation::choix('format', 'Format du fichier', [[FormatExport::Xlsx->value, FormatExport::Xlsx->libelle()], [FormatExport::Csv->value, FormatExport::Csv->libelle()]]),
        ];
        if ($acteur->can('victimes.exporter_donnees_sensibles') && $this->permissionExport() === 'victimes.exporter') {
            $champs[] = ['nom' => 'sensibles', 'type' => 'case', 'label' => 'Inclure l\'orientation sexuelle et l\'identité de genre (données sensibles)', 'requis' => false];
        }
        $champs[] = Confirmation::motDePasse();
        $source = $this->sourceExport($acteur, false);

        return Confirmation::fenetre('Exporter : '.$source->titre(), $source->perimetre().'. Aucun récit ni nom dans le fichier ; le téléchargement est enregistré dans le journal. Confirmez avec votre mot de passe.', 'Exporter', 'exporter', champs: $champs);
    }

    protected function acteurExport(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }

    /** @param array<string, mixed> $valeurs */
    public function exporter(array $valeurs = []): void
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);
        abort_unless($acteur->can($this->permissionExport()) && $acteur->can('exports.exporter'), 403);
        $format = FormatExport::tryFrom(is_string($valeurs['format'] ?? null) ? $valeurs['format'] : '');
        $mdp = is_string($valeurs['motDePasse'] ?? null) ? $valeurs['motDePasse'] : '';
        if ($format === null || $mdp === '') {
            $this->dispatch('toast', type: 'error', message: 'Choisissez un format et saisissez votre mot de passe.');

            return;
        }
        try {
            $source = $this->sourceExport($acteur, ($valeurs['sensibles'] ?? false) === true);
            $export = app(CreerExport::class)->handle($acteur, $source, $format, $mdp);
        } catch (ExportRefuse $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('telecharger', url: Adresses::temporarySignedRoute('exports.telecharger', now()->addMinutes(5), ['ulid' => $export->ulid]));
        $this->dispatch('toast', type: 'success', message: 'Export prêt : le téléchargement démarre.');
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CategorieCas;
use App\Models\MotifSansConsentement;
use App\Models\Referentiel;
use App\Models\TypeService;
use App\Models\TypeViolence;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Référentiels initiaux, tirés du code legacy (valeurs réelles de la base inconnues : Q-01, à compléter par l'import).
 * Idempotent par slug : ne modifie jamais un libellé déjà édité par un administrateur.
 */
class ReferentielsSeeder extends Seeder
{
    public function run(): void
    {
        $this->semer(TypeService::class, ['Informations utiles', 'Écoute et conseils', 'Consultations']);
        $this->semer(CategorieCas::class, ['Rejet au travail', 'Rejet familial']);
        $this->semer(TypeViolence::class, ['Violence morale', 'Violence physique', 'Violence sexuelle', 'Violence verbale']);
        // D-46 : motifs d'enregistrement sans consentement actif (paramétrables dans Référentiels).
        $this->semer(MotifSansConsentement::class, [
            'Danger imminent pour la personne', 'Urgence médicale ou vitale', 'Personne injoignable, protection immédiate',
            'Consentement en cours de recueil', 'Demande de l’autorité compétente', 'Autre motif (à préciser en commentaire)',
        ]);
    }

    /**
     * @param  class-string<Referentiel>  $modele
     * @param  list<string>  $libelles
     */
    private function semer(string $modele, array $libelles): void
    {
        foreach ($libelles as $ordre => $libelle) {
            $modele::query()->firstOrCreate(
                ['slug' => Str::slug($libelle)],
                ['libelle' => $libelle, 'ordre' => $ordre + 1, 'actif' => true],
            );
        }
    }
}

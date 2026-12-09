<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Enums\TypeTexteConsentement;
use App\Models\TexteConsentement;
use Illuminate\Database\Seeder;

/**
 * Versions initiales des textes de consentement : BROUILLONS à valider juridiquement (Q-12) avant usage réel.
 * Un texte publié est immuable ; une nouvelle version s'ajoute, elle ne remplace pas.
 */
class TexteConsentementSeeder extends Seeder
{
    public function run(): void
    {
        $textes = [
            ['2026-12-brouillon', TypeTexteConsentement::Standard, "BROUILLON À VALIDER PAR UN JURISTE.\nJ'accepte que BESYP enregistre les informations que je communique afin de m'accompagner. Ces informations sont confidentielles, accessibles aux seules personnes qui m'accompagnent, et je peux demander leur accès, leur correction ou leur effacement à tout moment."],
            ['2026-12-brouillon-m', TypeTexteConsentement::Mineur, "BROUILLON À VALIDER PAR UN JURISTE.\nEn tant que représentant légal ou autorité compétente, j'autorise BESYP à accompagner le mineur concerné et à enregistrer les informations nécessaires, dans le respect de la confidentialité et de la protection de l'enfant."],
        ];

        foreach ($textes as [$version, $type, $contenu]) {
            if (TexteConsentement::query()->where('version', $version)->exists()) {
                continue;
            }
            $texte = new TexteConsentement;
            $texte->forceFill(['version' => $version, 'type' => $type, 'contenu' => $contenu, 'publie_le' => now(), 'actif' => true])->save();
        }
    }
}

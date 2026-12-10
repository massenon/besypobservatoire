<?php

declare(strict_types=1);

namespace App\Support\Seo;

/** Données structurées JSON-LD des pages publiques (EX-SEO-05). Aucun balisage sur les zones privées. */
final class DonneesStructurees
{
    /** Drapeaux JSON : les balises HTML, esperluettes et guillemets sont échappés, le bloc ne peut pas fermer le <script>. */
    public const DRAPEAUX_JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    /** @return array<string, mixed> */
    public static function organisation(): array
    {
        $donnees = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => 'BESYP (Bénin Synergies PLUS)',
            'alternateName' => 'BESYPO Observatoire',
            'url' => PagesPubliques::url('accueil'),
            'logo' => PagesPubliques::absolue('images/ganho/icone-appli-512.png'),
            'description' => 'Observatoire de BESYP : plateforme sécurisée réservée au personnel pour le suivi des violences basées sur le genre.',
        ];
        if ($contact = config('besypo.contact_email')) {
            $donnees['contactPoint'] = ['@type' => 'ContactPoint', 'email' => (string) $contact, 'contactType' => 'customer support', 'availableLanguage' => 'fr'];
        }

        return $donnees;
    }

    /**
     * @param  list<array{nom: string, url: string}>  $elements  Du plus général au plus précis (la page courante en dernier).
     * @return array<string, mixed>
     */
    public static function filAriane(array $elements): array
    {
        $liste = [];
        foreach ($elements as $i => $element) {
            $liste[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $element['nom'], 'item' => $element['url']];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $liste];
    }

    /** @param array<string, mixed> $donnees */
    public static function enJson(array $donnees): string
    {
        // Les balises HTML sont échappées : le contenu ne peut pas fermer le <script>.
        return (string) json_encode($donnees, self::DRAPEAUX_JSON | JSON_THROW_ON_ERROR);
    }
}

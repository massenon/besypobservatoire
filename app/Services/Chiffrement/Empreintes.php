<?php

declare(strict_types=1);

namespace App\Services\Chiffrement;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Empreintes HMAC-SHA256 pour la recherche exacte et la détection de doublons sur des champs chiffrés.
 * Clé : BESYPO_HASH_KEY, distincte d'APP_KEY (BASE_DE_DONNEES §5). Sans clé configurée, rien n'est calculé : jamais de clé de repli.
 */
final class Empreintes
{
    public function __construct(private readonly string $cle) {}

    public static function depuisConfiguration(): self
    {
        return new self((string) config('besypo.hash_key'));
    }

    public function nom(?string $prenom, ?string $nom): ?string
    {
        $prenom = self::normaliser($prenom);
        $nom = self::normaliser($nom);
        if ($prenom === '' && $nom === '') {
            return null;
        }

        return $this->calculer($prenom.'|'.$nom);
    }

    public function telephone(?string $telephone): ?string
    {
        $chiffres = preg_replace('/[^0-9+]/', '', (string) $telephone) ?? '';

        return $chiffres === '' ? null : $this->calculer('tel:'.$chiffres);
    }

    public function email(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $this->calculer('mail:'.$email);
    }

    /** Minuscules, sans accents, espaces réduits : « Éloïse  DUPONT » et « eloise dupont » donnent la même empreinte. */
    public static function normaliser(?string $valeur): string
    {
        $valeur = mb_strtolower(trim((string) $valeur));
        $valeur = Str::ascii($valeur);
        $valeur = preg_replace('/[^a-z0-9]+/', ' ', $valeur) ?? $valeur;

        return trim($valeur);
    }

    private function calculer(string $message): string
    {
        if ($this->cle === '') {
            throw new RuntimeException('BESYPO_HASH_KEY n\'est pas configurée : impossible de calculer les empreintes.');
        }

        return hash_hmac('sha256', $message, $this->cle);
    }
}

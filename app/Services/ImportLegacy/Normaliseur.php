<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy;

use App\Domain\Enums\Genre;
use App\Domain\Enums\SituationMatrimoniale;
use App\Services\Chiffrement\Empreintes;
use Illuminate\Support\Carbon;
use Throwable;

/** Règles de nettoyage des valeurs legacy (BASE_DE_DONNEES §10.3). Aucune écriture, aucune dépendance à la base. */
final class Normaliseur
{
    /** Chaîne propre : encodage UTF-8, espaces, `null` si vide. */
    public static function texte(mixed $valeur, int $max = 0): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $texte = self::utf8((string) $valeur);
        $texte = trim($texte);
        if ($texte === '') {
            return null;
        }

        return $max > 0 ? mb_substr($texte, 0, $max) : $texte;
    }

    /** Texte libre : entités HTML décodées en UNE passe (le legacy échappait avant insertion), balises supprimées, espaces nettoyés. */
    public static function texteLibre(mixed $valeur): ?string
    {
        $texte = self::texte($valeur);
        if ($texte === null) {
            return null;
        }
        $texte = html_entity_decode($texte, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texte = trim(strip_tags($texte));

        return $texte === '' ? null : $texte;
    }

    /** Convertit en UTF-8 si l'octet de départ ne l'est pas (dumps latin1). */
    public static function utf8(string $texte): string
    {
        return mb_check_encoding($texte, 'UTF-8') ? $texte : mb_convert_encoding($texte, 'UTF-8', 'ISO-8859-1');
    }

    public static function aProblemeEncodage(mixed $valeur): bool
    {
        return is_string($valeur) && ! mb_check_encoding($valeur, 'UTF-8');
    }

    public static function email(mixed $valeur): ?string
    {
        $email = self::texte($valeur);
        if ($email === null) {
            return null;
        }
        $email = mb_strtolower($email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($email) <= 190 ? $email : null;
    }

    /** E.164 ; huit chiffres sans indicatif = numéro béninois. Invalide : null. */
    public static function telephone(mixed $valeur): ?string
    {
        $brut = self::texte($valeur);
        if ($brut === null) {
            return null;
        }
        $chiffres = preg_replace('/\D+/', '', $brut) ?? '';
        if (str_starts_with($chiffres, '00')) {
            $chiffres = substr($chiffres, 2);
        } elseif (! str_starts_with($brut, '+') && in_array(strlen($chiffres), [8, 10], true)) {
            $chiffres = '229'.$chiffres;
        }

        return preg_match('/^[1-9]\d{7,14}$/', $chiffres) === 1 ? '+'.$chiffres : null;
    }

    public static function genre(mixed $valeur): Genre
    {
        return match (Empreintes::normaliser(self::texte($valeur))) {
            'masculin', 'homme', 'm' => Genre::Masculin,
            'feminin', 'femme', 'f' => Genre::Feminin,
            default => Genre::NonPrecise,
        };
    }

    /** @return array{0: SituationMatrimoniale, 1: bool} valeur et indicateur « valeur inconnue » */
    public static function situation(mixed $valeur): array
    {
        $cle = Empreintes::normaliser(self::texte($valeur));
        if ($cle === '') {
            return [SituationMatrimoniale::NonPrecise, false];
        }

        return match (true) {
            str_starts_with($cle, 'celibataire') => [SituationMatrimoniale::Celibataire, false],
            str_starts_with($cle, 'marie') => [SituationMatrimoniale::Marie, false],
            str_starts_with($cle, 'divorce') => [SituationMatrimoniale::Divorce, false],
            str_starts_with($cle, 'veuf'), str_starts_with($cle, 'veuve') => [SituationMatrimoniale::Veuf, false],
            str_contains($cle, 'union libre'), str_contains($cle, 'concubinage') => [SituationMatrimoniale::UnionLibre, false],
            default => [SituationMatrimoniale::NonPrecise, true],
        };
    }

    /** Date valide, non future, hors `0000-00-00` : sinon null. */
    public static function date(mixed $valeur, bool $autoriseFutur = false): ?Carbon
    {
        $brut = self::texte($valeur);
        if ($brut === null || str_starts_with($brut, '0000-00-00')) {
            return null;
        }
        try {
            $date = Carbon::parse($brut);
        } catch (Throwable) {
            return null;
        }

        return ($date->year < 1900 || (! $autoriseFutur && $date->isFuture())) ? null : $date;
    }

    /** @return string|null heure `HH:MM:SS` ou null */
    public static function heure(mixed $valeur): ?string
    {
        $brut = self::texte($valeur);

        return $brut !== null && preg_match('/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $brut) === 1
            ? Carbon::parse($brut)->format('H:i:s')
            : null;
    }

    public static function nomPropre(?string $valeur): ?string
    {
        return $valeur === null ? null : mb_convert_case($valeur, MB_CASE_TITLE, 'UTF-8');
    }

    /** Nom de fichier de photo importable (jamais le fichier par défaut du gabarit legacy). */
    public static function nomPhoto(mixed $valeur): ?string
    {
        $nom = self::texte($valeur);
        if ($nom === null || strtolower($nom) === 'user.jpg') {
            return null;
        }
        $nom = basename(str_replace('\\', '/', $nom));

        return preg_match('/\.(jpe?g|png)$/i', $nom) === 1 ? $nom : null;
    }
}

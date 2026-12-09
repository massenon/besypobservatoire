<?php

declare(strict_types=1);

namespace App\Services\Journal;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Spatie\Activitylog\Models\Activity;

/**
 * Journal de sécurité et d'accès. RÈGLE : jamais de mot de passe, de jeton, de récit ni d'identité de victime.
 * IP tronquée (/24 IPv4, /48 IPv6), e-mail haché (HMAC) pour les échecs.
 */
final class Journal
{
    /** @param array<string, mixed> $proprietes */
    public static function securite(string $evenement, ?User $acteur = null, array $proprietes = []): void
    {
        $ip = self::ipTronquee(request()->ip());
        $route = request()->route()?->getName();
        $donnees = array_merge(['agent' => self::agentResume(request()->userAgent())], $proprietes);

        activity('securite')
            ->causedBy($acteur)
            ->event($evenement)
            ->withProperties($donnees)
            ->tap(function (Activity $activite) use ($ip, $route): void {
                $activite->setAttribute('ip', $ip);
                $activite->setAttribute('route', $route);
            })
            ->log($evenement);

        Log::channel('securite')->info($evenement, ['user_id' => $acteur?->id, 'ip' => $ip, 'route' => $route] + $donnees);
    }

    /**
     * Événement de gestion (comptes, paramètres) rattaché à un objet. Propriétés = noms de champs, statuts, décomptes :
     * jamais de valeur d'identité, d'adresse, de récit ni de secret.
     *
     * @param  array<string, mixed>  $proprietes
     */
    public static function gestion(string $log, string $evenement, ?User $acteur, ?Model $sujet = null, array $proprietes = []): void
    {
        $ip = self::ipTronquee(request()->ip());
        $route = request()->route()?->getName();

        $activite = activity($log)->causedBy($acteur)->event($evenement)->withProperties($proprietes);
        if ($sujet !== null) {
            $activite->performedOn($sujet);
        }
        $activite->tap(function (Activity $a) use ($ip, $route): void {
            $a->setAttribute('ip', $ip);
            $a->setAttribute('route', $route);
        })->log($evenement);
    }

    public static function empreinteEmail(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }

    public static function ipTronquee(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parties = explode('.', $ip);

            return $parties[0].'.'.$parties[1].'.'.$parties[2].'.0/24';
        }
        $binaire = @inet_pton($ip);
        if ($binaire === false) {
            return null;
        }
        $debut = substr($binaire, 0, 6).str_repeat("\0", 10);

        return inet_ntop($debut).'/48';
    }

    public static function agentResume(?string $agent): string
    {
        $agent = (string) $agent;
        $navigateur = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Autre',
        };
        $systeme = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'Autre',
        };

        return $navigateur.' / '.$systeme;
    }
}

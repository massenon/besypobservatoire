<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Préférences de notification par utilisateur et par événement (catalogue dans config/besypo.php).
 * Sans ligne enregistrée, les canaux par défaut du catalogue s'appliquent. Un événement `obligatoire` (sécurité) garde tous ses
 * canaux quoi que contienne la base : la préférence n'est ni affichée comme modifiable ni lue.
 */
final class PreferencesNotifications
{
    /**
     * Catalogue complet : code => libellé, aide, rôles destinataires, canaux proposés, canaux par défaut, obligatoire.
     *
     * @return array<string, array{libelle: string, aide: string, roles: list<string>, canaux: list<string>, defaut: list<string>, obligatoire: bool}>
     */
    public function catalogue(): array
    {
        /** @var array<string, array{libelle: string, aide: string, roles: list<string>, canaux: list<string>, defaut: list<string>, obligatoire: bool}> $catalogue */
        $catalogue = config('besypo.notifications.catalogue', []);

        return $catalogue;
    }

    /**
     * Événements qui concernent l'utilisateur (selon son rôle) avec les canaux actifs : code => ['base' => bool, 'mail' => bool].
     *
     * @return array<string, array{libelle: string, aide: string, canaux: list<string>, obligatoire: bool, base: bool, mail: bool}>
     */
    public function pourUtilisateur(User $user): array
    {
        $role = $user->estAdmin() ? 'admin' : 'pair';
        $stockees = DB::table('preferences_notifications')->where('user_id', $user->id)->get()->keyBy('code');
        $resultat = [];
        foreach ($this->catalogue() as $code => $def) {
            if (! in_array($role, $def['roles'], true)) {
                continue;
            }
            $ligne = $stockees->get($code);
            $actifs = $def['obligatoire'] ? $def['canaux'] : ($ligne !== null
                ? array_values(array_filter($def['canaux'], fn (string $c): bool => (bool) ($ligne->{$c} ?? false)))
                : $def['defaut']);
            $resultat[$code] = [
                'libelle' => $def['libelle'], 'aide' => $def['aide'], 'canaux' => $def['canaux'], 'obligatoire' => $def['obligatoire'],
                'base' => in_array('base', $actifs, true), 'mail' => in_array('mail', $actifs, true),
            ];
        }

        return $resultat;
    }

    /**
     * Canaux Laravel (`database`, `mail`) d'une notification pour un destinataire. Destinataire inconnu du catalogue : refus net.
     *
     * @return list<string>
     */
    public function canaux(object $notifiable, string $code): array
    {
        $def = $this->catalogue()[$code] ?? throw new InvalidArgumentException("Événement de notification inconnu : {$code}");
        $actifs = $def['defaut'];
        if ($def['obligatoire']) {
            $actifs = $def['canaux'];
        } elseif ($notifiable instanceof User) {
            $ligne = DB::table('preferences_notifications')->where('user_id', $notifiable->id)->where('code', $code)->first();
            if ($ligne !== null) {
                $actifs = array_values(array_filter($def['canaux'], fn (string $c): bool => (bool) ($ligne->{$c} ?? false)));
            }
        }

        return array_map(fn (string $c): string => $c === 'base' ? 'database' : 'mail', $actifs);
    }

    /**
     * Enregistre les choix (code => ['base' => bool, 'mail' => bool]). Les codes inconnus, hors rôle ou obligatoires sont ignorés.
     *
     * @param  array<string, array<string, mixed>>  $choix
     */
    public function enregistrer(User $user, array $choix): void
    {
        $modifiables = array_filter($this->pourUtilisateur($user), fn (array $d): bool => ! $d['obligatoire']);
        foreach ($modifiables as $code => $def) {
            $voulu = $choix[$code] ?? [];
            $base = in_array('base', $def['canaux'], true) && (bool) ($voulu['base'] ?? false);
            $mail = in_array('mail', $def['canaux'], true) && (bool) ($voulu['mail'] ?? false);
            DB::table('preferences_notifications')->updateOrInsert(
                ['user_id' => $user->id, 'code' => $code],
                ['base' => $base, 'mail' => $mail, 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }
}

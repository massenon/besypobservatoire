<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Enums\RoleUtilisateur;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Matrice de docs/instructions/ROLES_ET_PERMISSIONS.md §3 (rôles : super_admin, admin, pair).
 * Idempotent (firstOrCreate + syncPermissions). Le super_admin reçoit tout ; un Gate::before le confirme.
 * Un pair n'obtient une permission qu'avec une portée limitée à SES données (PairScope + Policies, phases 3 à 5).
 */
class RolesAndPermissionsSeeder extends Seeder
{
    private const S = 'super_admin';

    private const A = 'admin';

    private const P = 'pair';

    /** module.action => rôles autorisés. */
    private const MATRICE = [
        'tableau_bord.voir' => [self::S, self::A, self::P],

        'pairs.voir' => [self::S, self::A],
        'pairs.consulter' => [self::S, self::A],
        'pairs.creer' => [self::S, self::A],
        'pairs.modifier' => [self::S, self::A],
        'pairs.supprimer' => [self::S, self::A],
        'pairs.exporter' => [self::S, self::A],
        'pairs.approuver' => [self::S, self::A],
        'pairs.suspendre' => [self::S, self::A],

        'victimes.voir' => [self::S, self::A, self::P],
        'victimes.consulter' => [self::S, self::A, self::P],
        'victimes.consulter_donnees_sensibles' => [self::S, self::A, self::P],
        'victimes.creer' => [self::S, self::A, self::P],
        'victimes.modifier' => [self::S, self::A, self::P],
        'victimes.supprimer' => [self::S, self::A],
        'victimes.exporter' => [self::S, self::A],
        'victimes.exporter_donnees_sensibles' => [self::S], // jamais exporté par défaut
        'victimes.restaurer' => [self::S, self::A],
        'victimes.consulter_mineurs' => [self::S, self::A], // pair : formation validée (drapeau sur le compte)

        'cas.voir' => [self::S, self::A, self::P],
        'cas.consulter' => [self::S, self::A, self::P],
        'cas.creer' => [self::S, self::A, self::P],
        'cas.modifier' => [self::S, self::A, self::P],
        'cas.supprimer' => [self::S, self::A],
        'cas.exporter' => [self::S, self::A],
        'cas.attribuer' => [self::S, self::A],
        'cas.changer_statut' => [self::S, self::A, self::P],
        'cas.clore' => [self::S, self::A, self::P],
        'cas.restaurer' => [self::S, self::A],

        'suivis.voir' => [self::S, self::A, self::P],
        'suivis.consulter' => [self::S, self::A, self::P],
        'suivis.creer' => [self::S, self::A, self::P],
        'suivis.modifier' => [self::S, self::A, self::P],
        'suivis.supprimer' => [self::S, self::A],

        'referentiels.voir' => [self::S, self::A, self::P],
        'referentiels.creer' => [self::S, self::A],
        'referentiels.modifier' => [self::S, self::A],
        'referentiels.supprimer' => [self::S, self::A],

        'rapports.voir' => [self::S, self::A, self::P], // le pair ne voit que SES cas, effectifs < seuil masqués (RG-033)
        'rapports.exporter' => [self::S, self::A],
        'exports.exporter' => [self::S, self::A],

        // Chat INTERNE au personnel (admins et pairs), jamais avec la victime.
        'chat.voir' => [self::S, self::A, self::P],
        'chat.consulter' => [self::S, self::A, self::P],
        'chat.creer' => [self::S, self::A, self::P],

        'chat.archives_consulter' => [self::S, self::A], // historique importé : lecture seule, admins uniquement

        'droits.gerer' => [self::S, self::A],
        'import.consulter' => [self::S],

        'notifications.voir' => [self::S, self::A, self::P],
        'notifications.marquer_lu' => [self::S, self::A, self::P],
        'notifications.supprimer' => [self::S, self::A, self::P],

        'journal.voir' => [self::S, self::A], // l'admin ne voit pas les données sensibles
        'journal.consulter' => [self::S, self::A],
        'journal.exporter' => [self::S],
        'journal.purger' => [self::S],

        'parametres.voir' => [self::S, self::A],
        'parametres.modifier' => [self::S, self::A],
        'parametres.modifier_secrets' => [self::S],

        'utilisateurs_roles.voir' => [self::S],
        'utilisateurs_roles.consulter' => [self::S],
        'utilisateurs_roles.creer' => [self::S],
        'utilisateurs_roles.modifier' => [self::S],
        'utilisateurs_roles.supprimer' => [self::S],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(self::MATRICE) as $nom) {
            Permission::firstOrCreate(['name' => $nom, 'guard_name' => 'web']);
        }

        foreach (RoleUtilisateur::cases() as $role) {
            $modele = Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web']);
            $permissions = array_keys(array_filter(self::MATRICE, fn (array $roles) => in_array($role->value, $roles, true)));
            $modele->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

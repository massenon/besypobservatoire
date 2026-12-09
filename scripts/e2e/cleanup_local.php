<?php

/* Supprime les données créées par seed_local.php et par le parcours (comptes *.invalid, victimes, pièces, journaux liés). Base locale uniquement. */

use App\Models\PieceJointe;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! str_contains((string) config('database.connections.mysql.database'), 'besypo_laravel')) {
    fwrite(STDERR, "Refus : base ou environnement non local.\n");
    exit(1);
}

$baseline = json_decode((string) file_get_contents($argv[1] ?? ''), true) ?: [];
DB::statement('SET FOREIGN_KEY_CHECKS=0');
foreach (PieceJointe::withTrashed()->get() as $p) {
    Storage::disk('local')->delete($p->chemin);
}
foreach (['jobs', 'failed_jobs', 'messages', 'conversation_participants', 'conversations', 'preferences_notifications', 'pieces_jointes', 'attributions_cas', 'derogations_consentement', 'suivis_cas', 'cas_types_service', 'consentements', 'cas', 'victimes', 'textes_consentement', 'demandes_acces', 'demandes_droits', 'invitations'] as $t) {
    DB::table($t)->delete();
}
$ids = DB::table('users')->where('email', 'like', '%.invalid')->pluck('id');
DB::table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $ids)->delete();
DB::table('notifications')->whereIn('notifiable_id', $ids)->delete();
DB::table('sessions')->whereIn('user_id', $ids)->delete();
DB::table('users')->whereIn('id', $ids)->delete();
if (isset($baseline['activity'])) {
    DB::table('activity_log')->where('id', '>', $baseline['activity'])->delete();
}
if (isset($baseline['param'])) {
    DB::table('parametres')->whereNotIn('cle', $baseline['param'])->delete();
}
if (isset($baseline['notif'])) {
    DB::table('notifications')->whereNotIn('id', $baseline['notif'])->whereNotNull('id')->delete();
}
if (isset($baseline['seq'])) {
    DB::table('sequences_numeros')->delete();
    foreach ($baseline['seq'] as $l) {
        DB::table('sequences_numeros')->insert((array) $l);
    }
}
DB::table('sessions')->whereNotIn('id', $baseline['sessions'] ?? [])->delete();
DB::statement('SET FOREIGN_KEY_CHECKS=1');
foreach (['categories_cas', 'types_violence', 'types_service', 'motifs_sans_consentement'] as $t) {
    echo $t.': '.DB::table($t)->count()."\n";
}
echo "nettoyé\n";

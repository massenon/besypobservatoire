<?php

use App\Http\Controllers\ExportController;
use App\Http\Controllers\PieceJointeController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\ServiceWorkerController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\VerificationEmailController;
use App\Livewire\Admin\Demandes\Index as DemandesInscription;
use App\Livewire\Admin\Pairs\Fiche as FichePair;
use App\Livewire\Admin\Pairs\Formulaire as FormulairePair;
use App\Livewire\Admin\Pairs\Index as PairsIndex;
use App\Livewire\Admin\Parametres\Index as ParametresIndex;
use App\Livewire\Admin\Referentiels\Index as ReferentielsIndex;
use App\Livewire\Auth\Inscription;
use App\Livewire\Auth\Invitation;
use App\Livewire\Cas\Fiche as FicheCas;
use App\Livewire\Cas\Formulaire as FormulaireCas;
use App\Livewire\Cas\Index as CasIndex;
use App\Livewire\Messagerie\Archives as ArchivesMessagerie;
use App\Livewire\Messagerie\Index as MessagerieIndex;
use App\Livewire\Notifications\Centre as CentreNotifications;
use App\Livewire\Notifications\Preferences as PreferencesNotifications;
use App\Livewire\Partage\TableauDeBord;
use App\Livewire\Rapports\Index as RapportsIndex;
use App\Livewire\Victimes\Fiche as FicheVictime;
use App\Livewire\Victimes\Formulaire as FormulaireVictime;
use App\Livewire\Victimes\Index as VictimesIndex;
use Illuminate\Support\Facades\Route;

/*
 * Routes d'authentification (connexion, reset, 2FA) : Fortify, chemins français dans config/fortify.php.
 * Inscription du pair (3 étapes), vérification de l'e-mail et attente d'approbation : définies ici.
 * Aucune inscription ne donne accès : le compte reste `en_attente` jusqu'à l'approbation d'un administrateur.
 */

// Zone publique
Route::view('/', 'pages.accueil')->name('accueil');
Route::get('/robots.txt', RobotsController::class)->name('robots');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
// PWA : service worker unique (portée /) et page de repli hors connexion (publique, statique)
Route::get('/sw.js', ServiceWorkerController::class)->name('pwa.sw');
Route::view('/hors-ligne', 'pages.hors-ligne')->name('pwa.hors-ligne');

// Inscription du pair : publique, mais invisible pour un utilisateur déjà connecté
Route::get('/inscription', Inscription::class)->middleware('guest')->name('inscription');
Route::get('/verification-email', [VerificationEmailController::class, 'avis'])->name('verification.notice');
Route::get('/verification-email/{ulid}/{hash}', [VerificationEmailController::class, 'verifier'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
Route::post('/verification-email/envoyer', [VerificationEmailController::class, 'renvoyer'])->name('verification.send');
Route::view('/en-attente-approbation', 'auth.attente-approbation')->name('attente-approbation');

// Première connexion d'un pair invité : lien à usage unique (72 h), jeton haché en base
Route::get('/invitation/{jeton}', Invitation::class)->middleware(['guest', 'throttle:20,1'])->name('invitation.afficher');

// Session : verrouillage, masquage rapide, ping (authentifié, mais accessible quand la session est verrouillée)
Route::middleware(['auth'])->group(function () {
    Route::get('/verrouillage', [SessionController::class, 'afficher'])->name('session.verrouillage');
    Route::post('/verrouillage', [SessionController::class, 'deverrouiller'])->middleware('throttle:deverrouillage')->name('session.deverrouiller');
    Route::post('/session/ping', [SessionController::class, 'ping'])->name('session.ping');
    Route::post('/session/verrouiller', [SessionController::class, 'verrouiller'])->name('session.verrouiller');
    Route::post('/session/masquer', [SessionController::class, 'masquer'])->name('session.masquer');
});

// Sécurité du compte : accessible aux admins même sans 2FA (c'est là qu'ils l'activent)
Route::middleware(['auth', 'active'])->group(function () {
    Route::view('/profil/securite', 'profil.securite')->name('profil.securite');
    Route::post('/profil/deconnexion-autres-appareils', [SessionController::class, 'deconnecterAutresAppareils'])->name('profil.autres-appareils');
});

// Espace privé
Route::middleware(['auth', 'verified', 'active', '2fa.required'])->group(function () {
    Route::get('/tableau-de-bord', TableauDeBord::class)->name('tableau-de-bord');

    // Messagerie interne (personnel) et notifications : zone commune, périmètre appliqué par les requêtes et les Policies
    Route::get('/messages', MessagerieIndex::class)->middleware('permission:chat.voir')->name('messages.index');
    Route::get('/messages/{conversation}', MessagerieIndex::class)->where('conversation', '[0-9A-Za-z]{26}')->middleware('permission:chat.voir')->name('messages.show');
    Route::get('/notifications', CentreNotifications::class)->middleware('permission:notifications.voir')->name('notifications.index');
    Route::get('/notifications/preferences', PreferencesNotifications::class)->middleware('permission:notifications.voir')->name('notifications.preferences');

    // Pièces jointes : accès autorisé par Policy, 404 hors périmètre
    Route::get('/pieces-jointes/{ulid}', PieceJointeController::class)->where('ulid', '[0-9A-Za-z]{26}')->middleware('throttle:60,1')->name('pieces.telecharger');

    // Exports : URL signée à courte durée, usage unique, réservée à l'auteur (404 sinon)
    Route::get('/exports/{ulid}', ExportController::class)->where('ulid', '[0-9A-Za-z]{26}')->middleware(['signed', 'throttle:6,1', 'permission:exports.exporter'])->name('exports.telecharger');

    // Victimes : le même écran sert les deux zones (périmètre appliqué par la Policy et le scope `visiblePar`)
    Route::middleware('role:pair')->prefix('pair')->name('pair.')->group(function () {
        Route::get('/victimes', VictimesIndex::class)->middleware('permission:victimes.voir')->name('victimes.index');
        Route::get('/victimes/nouvelle', FormulaireVictime::class)->middleware('permission:victimes.creer')->name('victimes.creer');
        Route::get('/victimes/{victime}/modifier', FormulaireVictime::class)->where('victime', '[0-9A-Za-z]{26}')->middleware('permission:victimes.modifier')->name('victimes.modifier');
        Route::get('/victimes/{victime}', FicheVictime::class)->where('victime', '[0-9A-Za-z]{26}')->middleware('permission:victimes.consulter')->name('victimes.show');
        Route::get('/cas', CasIndex::class)->middleware('permission:cas.voir')->name('cas.index');
        Route::get('/cas/nouveau', FormulaireCas::class)->middleware('permission:cas.creer')->name('cas.creer');
        Route::get('/cas/{cas}/modifier', FormulaireCas::class)->where('cas', '[0-9A-Za-z]{26}')->middleware('permission:cas.modifier')->name('cas.modifier');
        Route::get('/cas/{cas}', FicheCas::class)->where('cas', '[0-9A-Za-z]{26}')->middleware('permission:cas.consulter')->name('cas.show');
        Route::get('/rapports', RapportsIndex::class)->middleware('permission:rapports.voir')->name('rapports.index');
    });

    Route::middleware('role:admin|super_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/tableau-de-bord', TableauDeBord::class)->middleware('permission:tableau_bord.voir')->name('tableau-de-bord');
        Route::get('/pairs', PairsIndex::class)->middleware('permission:pairs.voir')->name('pairs.index');
        Route::get('/pairs/nouveau', FormulairePair::class)->middleware('permission:pairs.creer')->name('pairs.creer');
        Route::get('/pairs/{pair}/modifier', FormulairePair::class)->middleware('permission:pairs.modifier')->name('pairs.modifier');
        Route::get('/pairs/{pair}', FichePair::class)->middleware('permission:pairs.consulter')->name('pairs.show');
        Route::get('/victimes', VictimesIndex::class)->middleware('permission:victimes.voir')->name('victimes.index');
        Route::get('/victimes/nouvelle', FormulaireVictime::class)->middleware('permission:victimes.creer')->name('victimes.creer');
        Route::get('/victimes/{victime}/modifier', FormulaireVictime::class)->where('victime', '[0-9A-Za-z]{26}')->middleware('permission:victimes.modifier')->name('victimes.modifier');
        Route::get('/victimes/{victime}', FicheVictime::class)->where('victime', '[0-9A-Za-z]{26}')->middleware('permission:victimes.consulter')->name('victimes.show');
        Route::get('/cas', CasIndex::class)->middleware('permission:cas.voir')->name('cas.index');
        Route::get('/cas/nouveau', FormulaireCas::class)->middleware('permission:cas.creer')->name('cas.creer');
        Route::get('/cas/{cas}/modifier', FormulaireCas::class)->where('cas', '[0-9A-Za-z]{26}')->middleware('permission:cas.modifier')->name('cas.modifier');
        Route::get('/cas/{cas}', FicheCas::class)->where('cas', '[0-9A-Za-z]{26}')->middleware('permission:cas.consulter')->name('cas.show');
        Route::get('/rapports', RapportsIndex::class)->middleware('permission:rapports.voir')->name('rapports.index');
        Route::get('/messages/archives', ArchivesMessagerie::class)->middleware('permission:chat.archives_consulter')->name('messages.archives');
        Route::get('/messages/archives/{conversation}', ArchivesMessagerie::class)->where('conversation', '[0-9A-Za-z]{26}')->middleware('permission:chat.archives_consulter')->name('messages.archives.show');
        Route::get('/referentiels', ReferentielsIndex::class)->middleware('permission:referentiels.voir')->name('referentiels.index');
        Route::get('/parametres', ParametresIndex::class)->middleware('permission:parametres.voir')->name('parametres.index');
        Route::get('/demandes-inscription', DemandesInscription::class)->middleware('permission:pairs.approuver')->name('demandes.index');
    });
});

<?php

use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\VerificationEmailController;
use App\Livewire\Admin\Demandes\Index as DemandesInscription;
use App\Livewire\Auth\Inscription;
use App\Livewire\Partage\TableauDeBord;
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

// Inscription du pair : publique, mais invisible pour un utilisateur déjà connecté
Route::get('/inscription', Inscription::class)->middleware('guest')->name('inscription');
Route::get('/verification-email', [VerificationEmailController::class, 'avis'])->name('verification.notice');
Route::get('/verification-email/{ulid}/{hash}', [VerificationEmailController::class, 'verifier'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
Route::post('/verification-email/envoyer', [VerificationEmailController::class, 'renvoyer'])->name('verification.send');
Route::view('/en-attente-approbation', 'auth.attente-approbation')->name('attente-approbation');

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

    Route::middleware('role:admin|super_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::view('/tableau-de-bord', 'pages.admin.tableau-de-bord')->name('tableau-de-bord');
        Route::get('/demandes-inscription', DemandesInscription::class)->middleware('permission:pairs.approuver')->name('demandes.index');
    });
});

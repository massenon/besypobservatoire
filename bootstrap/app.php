<?php

use App\Http\Middleware\AppliquerPolitiqueSession;
use App\Http\Middleware\CompresserReponse;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ExigerDoubleFacteur;
use App\Http\Middleware\LimiterDemandesReinitialisation;
use App\Http\Middleware\SecurityHeaders;
use App\Services\Journal\Journal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Compression applicative : la plus externe, pour compresser la réponse définitive (en-têtes de sécurité posés).
        $middleware->prepend(CompresserReponse::class);

        // En-têtes de sécurité sur TOUTES les réponses (y compris pages d'erreur).
        $middleware->append(SecurityHeaders::class);

        // Politique de session et plafond des demandes de réinitialisation sur tout le groupe web
        // (y compris /livewire/update).
        $middleware->appendToGroup('web', [
            LimiterDemandesReinitialisation::class,
            AppliquerPolitiqueSession::class,
        ]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            '2fa.required' => ExigerDoubleFacteur::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Journal des accès refusés (403), sans contenu métier : route, rôle de l'acteur, IP tronquée.
        $exceptions->render(function (Throwable $e, Request $request) {
            $statut = $e instanceof AuthorizationException ? 403 : ($e instanceof HttpExceptionInterface ? $e->getStatusCode() : null);
            if ($statut === 403) {
                Journal::securite('acces.refuse', $request->user());
            }

            return null;
        });

        // Lien de vérification d'e-mail expiré ou altéré : retour à la page de renvoi, pas d'écran d'erreur brut.
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            return $request->routeIs('verification.verify')
                ? redirect()->route('verification.notice')->with('toast', ['type' => 'warning', 'message' => 'Ce lien a expiré ou n\'est pas valable. Demandez-en un nouveau.'])
                : null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

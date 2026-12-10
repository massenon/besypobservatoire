<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Compression applicative (Brotli si l'extension existe, sinon gzip) des réponses HTML, JSON, XML et JavaScript générées par PHP
 * (EX-PER-10). Filet de sécurité pour les hébergements sans mod_deflate : si le serveur compresse déjà, il ne recompresse pas une
 * réponse portant `Content-Encoding`. Les fichiers statiques relèvent du serveur web (public/.htaccess).
 * Jamais appliquée aux flux, aux téléchargements ni aux réponses partielles.
 */
final class CompresserReponse
{
    private const SEUIL_OCTETS = 1024;

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        /** @var SymfonyResponse $reponse */
        $reponse = $next($request);

        if (! config('besypo.performance.compression_applicative', true)
            || ! ($reponse instanceof Response || $reponse instanceof JsonResponse)
            || $request->isMethod('HEAD')
            || $reponse->headers->has('Content-Encoding')
            || $reponse->headers->has('Content-Range')
            || $reponse->getStatusCode() === 204 || $reponse->getStatusCode() === 304
            || ! $this->typeCompressible((string) $reponse->headers->get('Content-Type'))) {
            return $reponse;
        }

        $contenu = (string) $reponse->getContent();
        if (strlen($contenu) < self::SEUIL_OCTETS) {
            return $reponse;
        }

        $accepte = strtolower((string) $request->headers->get('Accept-Encoding'));
        if (str_contains($accepte, 'br') && function_exists('brotli_compress')) {
            $compresse = brotli_compress($contenu, 5);
            $codage = 'br';
        } elseif (str_contains($accepte, 'gzip')) {
            $compresse = gzencode($contenu, 6);
            $codage = 'gzip';
        } else {
            $this->varier($reponse);

            return $reponse;
        }
        if ($compresse === false) {
            return $reponse;
        }

        $reponse->setContent($compresse);
        $reponse->headers->set('Content-Encoding', $codage);
        $reponse->headers->set('Content-Length', (string) strlen($compresse));
        $this->varier($reponse);

        return $reponse;
    }

    private function varier(SymfonyResponse $reponse): void
    {
        $reponse->setVary('Accept-Encoding', false);
    }

    private function typeCompressible(string $type): bool
    {
        return (bool) preg_match('#^(text/|application/(json|xml|javascript|manifest\+json|ld\+json)|image/svg\+xml)#i', $type);
    }
}

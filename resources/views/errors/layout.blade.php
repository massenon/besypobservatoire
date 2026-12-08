{{-- Gabarit autonome des pages d'erreur : n'utilise ni session, ni authentification (peut s'afficher avant leur démarrage). --}}
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titre') | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-paper text-ink">
    <a href="#contenu" class="skip-link">Aller au contenu</a>
    <div class="auth-wrap">
        <div class="auth-card text-center">
            <p class="mb-6"><a href="{{ url('/') }}" class="pub-logo pub-logo-dark" title="BESYP Observatoire : accueil">BESYP Observatoire</a></p>
            <main id="contenu" tabindex="-1">
                <p class="bp-hint" aria-hidden="true">Erreur @yield('code')</p>
                <h1 class="my-3">@yield('titre')</h1>
                <p class="mb-6">@yield('message')</p>
                @hasSection('actions')
                    @yield('actions')
                @else
                    <a href="{{ url('/') }}" class="bp-btn bp-btn-primary">Retour à l'accueil</a>
                @endif
            </main>
            @if (request()->attributes->has('correlation'))
                <p class="bp-hint mt-4">Réf. {{ request()->attributes->get('correlation') }}</p>
            @endif
        </div>
    </div>
</body>
</html>

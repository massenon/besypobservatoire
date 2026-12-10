{{-- Page de repli hors connexion : publique, statique, mise en cache par le service worker. Aucune donnée de l'utilisateur ni de session. --}}
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="rgb(11, 11, 20)">
    <title>Hors connexion | {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-paper text-ink">
    <a href="#contenu" class="skip-link">Aller au contenu</a>
    <div class="spectrum-line" aria-hidden="true"></div>
    <div class="auth-wrap">
        <div class="auth-card text-center">
            <p class="auth-brand auth-brand-always"><img src="{{ asset('images/ganho/logo-couleur-416w.webp') }}" width="416" height="132" alt="GANXÔ, logo" title="GANXÔ"></p>
            <main id="contenu" tabindex="-1">
                <p class="gn-eyebrow" aria-hidden="true">Hors connexion</p>
                <h1 class="my-3">Vous n'êtes pas connecté·e à Internet</h1>
                <p class="mb-6">Les dossiers ne sont jamais conservés sur cet appareil : ils ne sont donc pas disponibles hors connexion. Rétablissez votre connexion, puis réessayez.</p>
                <a href="{{ url('/') }}" class="bp-btn bp-btn-primary">Réessayer</a>
            </main>
        </div>
    </div>
</body>
</html>

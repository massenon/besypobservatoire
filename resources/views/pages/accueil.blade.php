<x-layouts.public title="Accueil" description="Observatoire de BESYP : plateforme sécurisée réservée au personnel pour le suivi des violences basées sur le genre.">
    <section class="hero pub-container">
        <h1>Observatoire BESYP</h1>
        <p class="mt-4">Plateforme sécurisée réservée aux administrateurs et aux pairs éducateurs de BESYP pour accompagner les victimes de violences basées sur le genre, dans le respect de leur confidentialité.</p>
        <p class="mt-6">
            @auth
                <a href="{{ route('tableau-de-bord') }}" class="bp-btn bp-btn-primary">Accéder à mon espace</a>
            @else
                <a href="{{ route('login') }}" class="bp-btn bp-btn-primary">Se connecter</a>
                <a href="{{ route('inscription') }}" class="bp-btn bp-btn-secondary">Demander l'accès (pair éducateur)</a>
            @endauth
        </p>
    </section>
</x-layouts.public>

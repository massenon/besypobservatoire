<x-layouts.public title="Accueil" description="Observatoire de BESYP : plateforme sécurisée réservée au personnel pour le suivi des violences basées sur le genre."
                  :jsonld="[\App\Support\Seo\DonneesStructurees::organisation()]">
    <section class="hero on-dark">
        <div class="pub-container hero-grid">
            <div>
                <p class="gn-eyebrow">BESYPO Observatoire</p>
                <h1>Observatoire <span class="gn-gradient-text">BESYP</span></h1>
                <p>Plateforme sécurisée réservée aux administrateurs et aux pairs éducateurs de BESYP pour accompagner les victimes de violences basées sur le genre, dans le respect de leur confidentialité.</p>
                <p class="hero-actions">
                    @auth
                        <a href="{{ route('tableau-de-bord') }}" class="bp-btn bp-btn-light">Accéder à mon espace</a>
                    @else
                        <a href="{{ route('login') }}" class="bp-btn bp-btn-light">Se connecter</a>
                        <a href="{{ route('inscription') }}" class="bp-btn bp-btn-on-night">Demander l'accès (pair éducateur)</a>
                    @endauth
                </p>
            </div>
            <div class="gn-arch">
                <img src="{{ asset('images/ganho/photo-amitie.webp') }}" width="640" height="960" decoding="async" fetchpriority="high"
                     alt="Deux amies qui s'enlacent en souriant, sur fond rouge" title="Deux amies qui s'enlacent en souriant">
            </div>
        </div>
    </section>
    <section class="gn-section gn-section-soft" aria-labelledby="titre-principes">
        <div class="pub-container">
            <h2 id="titre-principes" class="mb-6">Nos principes</h2>
            <div class="gn-features">
                <div class="gn-feature">
                    <span class="gn-feature-icon"><x-ui.icon name="lock" /></span>
                    <h3>Confidentialité</h3>
                    <p>Aucune donnée n'est publiée. L'accès est réservé au personnel de BESYP, avec double authentification pour les administrateurs.</p>
                </div>
                <div class="gn-feature">
                    <span class="gn-feature-icon"><x-ui.icon name="users" /></span>
                    <h3>Pairs éducateurs</h3>
                    <p>Chaque pair suit ses victimes et ses cas, avec un masquage rapide de l'écran sur le terrain.</p>
                </div>
                <div class="gn-feature">
                    <span class="gn-feature-icon"><x-ui.icon name="shield" /></span>
                    <h3>Suivi des cas</h3>
                    <p>Un historique clair, des statuts lisibles et un accompagnement tracé de l'ouverture à la clôture.</p>
                </div>
            </div>
        </div>
    </section>
</x-layouts.public>

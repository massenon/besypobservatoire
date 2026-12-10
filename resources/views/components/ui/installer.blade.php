{{-- Invitation d'installation de l'application (EX-PWA-03) : apparaît après un délai, jamais pendant une saisie ni une fenêtre ouverte,
     repoussée de 14 jours après fermeture ; consigne manuelle sur iOS. Conservée d'une page à l'autre (wire:navigate). --}}
@persist('installer')
    <div class="install-card" role="region" aria-labelledby="installer-titre" x-data="installPrompt" x-show="visible" x-cloak data-testid="installer">
        <p id="installer-titre" class="install-titre">Installer l'application</p>
        <p x-show="canPrompt">Ajoutez BESYPO Observatoire à votre écran d'accueil pour y accéder plus vite.</p>
        <p x-show="ios">Sur iPhone et iPad : touchez le bouton Partager de Safari, puis « Sur l'écran d'accueil ».</p>
        <div class="install-actions">
            <button type="button" class="bp-btn bp-btn-sm bp-btn-primary" x-show="canPrompt" @click="installer" data-testid="installer-oui">Installer</button>
            <button type="button" class="bp-btn bp-btn-sm bp-btn-secondary" @click="fermer" data-testid="installer-plus-tard">Plus tard</button>
        </div>
    </div>
@endpersist

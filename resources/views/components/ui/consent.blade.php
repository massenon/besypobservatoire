@php($matomo = config('besypo.analytics'))
@if (! empty($matomo['url']) && ! empty($matomo['site_id']))
    <div id="bp-consent" class="consent-banner" role="region" aria-label="Mesure d'audience" hidden
         data-matomo-url="{{ rtrim($matomo['url'], '/') }}" data-matomo-site="{{ $matomo['site_id'] }}">
        <p><strong>Mesure d'audience.</strong> Avec votre accord, nous mesurons la fréquentation de ce site avec un outil hébergé par BESYP, sans cookie tiers ni transmission à des régies publicitaires. Aucune mesure n'a lieu dans l'espace privé.</p>
        <div class="consent-actions">
            <button type="button" class="bp-btn bp-btn-sm bp-btn-primary" data-consent="oui">Accepter</button>
            <button type="button" class="bp-btn bp-btn-sm bp-btn-secondary" data-consent="non">Refuser</button>
        </div>
    </div>
@endif

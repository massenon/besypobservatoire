{{--
    Gestion centralisée du <head> SEO (EX-SEO-04, 05, 09). Une seule initialisation par page, aucune balise dépréciée
    (pas de keywords). Canonical, Open Graph, Twitter Card et JSON-LD uniquement pour les pages indexables ;
    toute autre page reçoit seulement `robots` (noindex) et ne révèle rien.
--}}
@props(['titre', 'description' => '', 'robots' => 'noindex, nofollow', 'jsonld' => [], 'image' => 'images/ganho/og-default-1200x630.png'])
@php
    $indexable = str_starts_with($robots, 'index');
    $url = $indexable ? \App\Support\Seo\PagesPubliques::absolue(request()->path() === '/' ? '/' : request()->path()) : null;
    $imageAbsolue = \App\Support\Seo\PagesPubliques::absolue($image);
@endphp
<meta name="robots" content="{{ $robots }}">
<title>{{ $titre }}</title>
@if ($description !== '')
    <meta name="description" content="{{ $description }}">
@endif
@if ($indexable)
    <link rel="canonical" href="{{ $url }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:locale" content="fr_FR">
    <meta property="og:title" content="{{ $titre }}">
    @if ($description !== '')
        <meta property="og:description" content="{{ $description }}">
    @endif
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:image" content="{{ $imageAbsolue }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="BESYPO Observatoire, logo GANXÔ">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $titre }}">
    @if ($description !== '')
        <meta name="twitter:description" content="{{ $description }}">
    @endif
    <meta name="twitter:image" content="{{ $imageAbsolue }}">
    @foreach ($jsonld as $bloc)
        <script type="application/ld+json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">@json($bloc, \App\Support\Seo\DonneesStructurees::DRAPEAUX_JSON)</script>
    @endforeach
@endif

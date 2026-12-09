@props(['title' => 'Observatoire', 'description' => '', 'robots' => 'noindex, nofollow', 'zone' => 'publique', 'locked' => false, 'neutre' => false])
@php
    $connecte = auth()->check() && $zone === 'privee';
    $politique = $connecte ? app(\App\Services\Securite\PolitiqueSession::class) : null;
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="{{ $robots }}">
    <title>{{ $neutre ? $title : $title.' | '.config('app.name') }}</title>
    @if ($description !== '')
        <meta name="description" content="{{ $description }}">
    @endif
    @if ($neutre)
        {{-- Écran neutre : aucune marque, y compris dans l'onglet. --}}
        <link rel="icon" href="data:,">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/ganho/icone-appli-32.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/ganho/icone-appli-180.png') }}">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <meta name="theme-color" content="rgb(11, 11, 20)">
    @endif
    <link rel="preload" href="{{ Vite::asset('resources/fonts/Montserrat-latin-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-paper text-ink"
      data-zone="{{ $zone }}"
      data-toast="{{ json_encode(session('toast')) }}"
      @if ($connecte)
          data-lock-after="{{ $politique->delaiVerrouillage(auth()->user()) }}"
          data-lock-url="{{ route('session.verrouiller') }}"
          data-locked-url="{{ route('session.verrouillage') }}"
          data-ping-url="{{ route('session.ping') }}"
          data-locked="{{ $locked ? '1' : '0' }}"
      @endif>
    <a href="#contenu" class="skip-link">Aller au contenu</a>
    {{ $slot }}
    @persist('toasts')
        <div id="bp-toasts" aria-live="polite"></div>
    @endpersist
    @livewireScripts
</body>
</html>

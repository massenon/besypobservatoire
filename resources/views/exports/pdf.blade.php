<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $source->titre() }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: rgb(23,19,43); }
        h1 { font-size: 16px; margin: 0 0 4px; color: rgb(43,51,201); }
        p { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid rgb(201,194,217); padding: 4px 6px; text-align: left; }
        th { background: rgb(241,236,250); }
        td.num { text-align: right; }
        .note { color: rgb(85,80,107); font-size: 9px; }
        tr.total td, tr.total th { font-weight: bold; background: rgb(248,241,255); }
    </style>
</head>
<body>
    <h1>{{ $source->titre() }}</h1>
    <p>BESYPO Observatoire — {{ $source->perimetre() }}</p>
    <p class="note">Généré le {{ $genereLe->format('d/m/Y à H:i') }}. Document confidentiel : ne contient aucun nom ni récit.</p>
    <table>
        <thead><tr>@foreach ($source->colonnes() as $c)<th scope="col">{{ $c }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($lignes as $ligne)
                <tr @class(['total' => ($ligne[0] ?? '') === 'Total'])>
                    @foreach ($ligne as $i => $cellule)
                        @if ($i === 0)<th scope="row">{{ $cellule }}</th>@else<td class="num">{{ is_numeric($cellule) ? number_format((float) $cellule, is_int($cellule) ? 0 : 1, ',', ' ') : $cellule }}</td>@endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    @foreach ($source->notes() as $note)<p class="note">{{ $note }}</p>@endforeach
</body>
</html>

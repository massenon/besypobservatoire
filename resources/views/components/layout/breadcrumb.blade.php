@props(['items' => []])
@if (count($items))
    @php($parent = $items[count($items) - 2] ?? null)
    <nav class="breadcrumb" aria-label="Fil d'Ariane">
        @if ($parent && ! empty($parent['url']))
            <a class="breadcrumb-back" href="{{ $parent['url'] }}" wire:navigate>&larr; {{ $parent['label'] }}</a>
        @endif
        <ol class="breadcrumb-full">
            @foreach ($items as $i => $item)
                <li @if ($loop->last) aria-current="page" @endif>
                    @if (! $loop->last && ! empty($item['url']))
                        <a href="{{ $item['url'] }}" wire:navigate>{{ $item['label'] }}</a>
                    @else
                        {{ $item['label'] }}
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif

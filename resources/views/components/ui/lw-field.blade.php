@props(['name', 'label', 'type' => 'text', 'autocomplete' => null, 'hint' => null, 'required' => false, 'inputmode' => null, 'placeholder' => null, 'live' => false])
@php
    $err = $errors->first($name);
    $id = 'f-'.$name;
    $decrit = trim(($hint ? $id.'-hint ' : '').($err ? $id.'-err' : ''));
@endphp
<div class="bp-field">
    <label class="bp-label" for="{{ $id }}">{{ $label }}@if ($required) <span class="bp-req">(obligatoire)</span>@endif</label>
    <input class="bp-input" id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" wire:model{{ $live ? '.live.debounce.400ms' : '' }}="{{ $name }}"
           @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
           @if ($inputmode) inputmode="{{ $inputmode }}" @endif
           @if ($placeholder) placeholder="{{ $placeholder }}" @endif
           @if ($required) required aria-required="true" @endif
           @if ($err) aria-invalid="true" @endif
           @if ($decrit !== '') aria-describedby="{{ $decrit }}" @endif
           {{ $attributes }}>
    @if ($hint) <p class="bp-hint" id="{{ $id }}-hint">{{ $hint }}</p> @endif
    @if ($err) <p class="bp-error" id="{{ $id }}-err">{{ $err }}</p> @endif
</div>

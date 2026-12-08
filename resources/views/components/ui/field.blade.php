@props(['name', 'label', 'type' => 'text', 'autocomplete' => null, 'hint' => null, 'required' => false, 'value' => null])
@php($err = $errors->first($name))
<div class="bp-field">
    <label class="bp-label" for="{{ $name }}">{{ $label }}@if ($required) (obligatoire)@endif</label>
    <input class="bp-input" id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
           @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
           @if ($required) required @endif
           @if ($err) aria-invalid="true" @endif
           @if ($hint || $err) aria-describedby="{{ trim(($hint ? $name.'-hint ' : '').($err ? $name.'-err' : '')) }}" @endif
           {{ $attributes }}>
    @if ($hint) <p class="bp-hint" id="{{ $name }}-hint">{{ $hint }}</p> @endif
    @if ($err) <p class="bp-error" id="{{ $name }}-err" role="alert">{{ $err }}</p> @endif
</div>

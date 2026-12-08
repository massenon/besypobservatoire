@props(['name', 'label', 'autocomplete' => 'new-password', 'hint' => null, 'required' => true, 'strength' => false])
@php
    $err = $errors->first($name);
    $id = 'f-'.$name;
    $decrit = trim(($hint ? $id.'-hint ' : '').($strength ? $id.'-force ' : '').($err ? $id.'-err' : ''));
@endphp
<div class="bp-field" x-data="champMotDePasse">
    <label class="bp-label" for="{{ $id }}">{{ $label }}@if ($required) <span class="bp-req">(obligatoire)</span>@endif</label>
    <div class="bp-pwd">
        <input class="bp-input" id="{{ $id }}" name="{{ $name }}" wire:model="{{ $name }}" x-bind:type="type" type="password"
               @if ($strength) x-on:input="evaluer" @endif
               autocomplete="{{ $autocomplete }}" autocapitalize="none" spellcheck="false"
               @if ($required) required aria-required="true" @endif
               @if ($err) aria-invalid="true" @endif
               @if ($decrit !== '') aria-describedby="{{ $decrit }}" @endif>
        <button type="button" class="bp-pwd-toggle" x-on:click="basculer" x-bind:aria-pressed="pressed" aria-label="Afficher le mot de passe" x-bind:title="titre">
            <span x-text="mot">Afficher</span>
        </button>
    </div>
    @if ($hint) <p class="bp-hint" id="{{ $id }}-hint">{{ $hint }}</p> @endif
    @if ($strength)
        <p class="bp-hint bp-strength" id="{{ $id }}-force" x-bind:data-niveau="niveau" aria-live="polite">
            <span class="bp-strength-bar" aria-hidden="true"><span></span></span>
            <span x-text="libelle">Force du mot de passe : saisissez-le pour l'évaluer.</span>
        </p>
    @endif
    @if ($err) <p class="bp-error" id="{{ $id }}-err">{{ $err }}</p> @endif
</div>

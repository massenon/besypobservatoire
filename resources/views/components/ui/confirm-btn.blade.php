@props(['config', 'submit' => false])
{{-- Bouton qui ouvre une confirmation SweetAlert2 (resources/js/confirm.js). Sans `appel` dans la configuration, le formulaire parent est soumis (`submit`). --}}
<button type="{{ $submit ? 'submit' : 'button' }}" data-swal="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) }}" {{ $attributes->merge(['class' => 'bp-btn']) }}>{{ $slot }}</button>

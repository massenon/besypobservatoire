<x-layouts.auth title="Vérifiez votre e-mail">
    <h1 class="mb-4">Vérifiez votre e-mail</h1>
    <p class="mb-4">
        @if (session('inscription_email'))
            Si votre demande a pu être enregistrée, un lien de confirmation a été envoyé à <strong>{{ session('inscription_email') }}</strong>.
        @else
            Un lien de confirmation vous a été envoyé par e-mail.
        @endif
        Il est valable 60 minutes.
    </p>
    <p class="bp-hint mb-4">Pensez à regarder dans vos courriers indésirables. Une fois l'adresse confirmée, un administrateur examinera votre demande : aucun accès n'est donné avant son approbation.</p>

    @if (session('status') === 'verification-link-sent')
        <div class="bp-alert bp-alert-success" role="status">Si une demande en attente existe pour cette adresse, un nouveau lien vient d'être envoyé.</div>
    @endif

    <h2 class="mb-2">Pas reçu le lien ?</h2>
    <form method="POST" action="{{ route('verification.send') }}" novalidate>
        @csrf
        <x-ui.field name="email" label="Adresse e-mail utilisée pour l'inscription" type="email" autocomplete="email" :required="true" :value="session('inscription_email')" />
        <button type="submit" class="bp-btn bp-btn-primary bp-btn-block">Renvoyer le lien</button>
    </form>
    <p class="mt-4 text-center"><a href="{{ route('login') }}">Retour à la connexion</a></p>
</x-layouts.auth>

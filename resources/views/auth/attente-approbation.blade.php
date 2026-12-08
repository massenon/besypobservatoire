<x-layouts.auth title="Demande en attente d'approbation">
    <h1 class="mb-4">Votre demande est en attente</h1>
    <div class="bp-alert bp-alert-info" role="status">
        Votre adresse e-mail est confirmée. Un administrateur examine maintenant votre demande.
    </div>
    <p class="mb-4">Vous recevrez un e-mail dès qu'une décision sera prise (réponse annoncée sous {{ config('besypo.inscription.delai_reponse_annonce') }}). Tant que la demande n'est pas approuvée, vous ne pouvez pas vous connecter.</p>
    <p class="bp-hint mb-6">Vous n'avez rien d'autre à faire. Il est inutile de refaire une demande : cela n'accélère pas le traitement.</p>
    <a class="bp-btn bp-btn-secondary bp-btn-block" href="{{ route('login') }}">Retour à la connexion</a>
</x-layouts.auth>

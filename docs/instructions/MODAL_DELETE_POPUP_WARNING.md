# Confirmation de suppression

> **Mise à jour 2026-12-07** : identifiants publics = ULID (colonne `ulid`) ; statuts de cas `ouvert / en_cours / transmis / clos` ; pas de mode sombre. Voir [DECISIONS.md](DECISIONS.md).

Remplace les scripts legacy `delete_*.php` (GET anonyme, injection SQL). Toute suppression est : **POST/DELETE Livewire**, autorisée par Policy, **logique** (SoftDeletes), confirmée par SweetAlert2, journalisée, annulable.

## 1. Niveaux
| Niveau | Objets | Confirmation |
|---|---|---|
| N1 simple | suivi, notification, filtre, référentiel inutilisé | Popup « Supprimer ? » Annuler / Supprimer + toast avec **Annuler (30 s)** |
| N2 sensible | pair, catégorie/type utilisés (impossible : désactiver), cas | Popup avec résumé d'impact (« 12 cas associés seront archivés ») + case « Je comprends » |
| N3 critique | victime (données sensibles), purge définitive, export massif | **Double confirmation** : popup d'impact + saisie du mot de confirmation (nom ou « SUPPRIMER ») + **confirmation du mot de passe** (`password.confirm`, 15 min) |
Suppression **définitive** (`forceDelete`) : super admin uniquement, après délai de rétention (90 jours dans la corbeille), via commande planifiée ou écran « Corbeille » ; irréversible, N3.

## 2. Règles (R-D)
R-D1 Bouton « Supprimer » = `variant="danger"`, jamais le focus par défaut dans la popup : le focus initial est sur **Annuler** (`focusCancel: true`). R-D2 Texte explicite : nom de l'objet, conséquence, réversibilité. Exemple : « Supprimer la catégorie « Rejet familial » ? Elle sera désactivée et n'apparaîtra plus dans les formulaires. Vous pourrez la restaurer. » R-D3 Ordre des boutons : Annuler à gauche, Supprimer à droite (rouge, `--red`). R-D4 `Échap` et clic extérieur = annuler. R-D5 L'action serveur revérifie : `authorize('delete', $m)`, état (pas déjà supprimé), dépendances ; la popup n'est pas une sécurité. R-D6 Dépendances bloquantes : message clair (« 3 cas utilisent ce type : désactivez-le plutôt ») sans popup de confirmation. R-D7 Suppression en cascade logique : les suivis d'un cas supprimé sont supprimés logiquement dans la même transaction ; restauration symétrique. R-D8 Rate-limit : 30 suppressions/h/utilisateur ; alerte admin au-delà. R-D9 Jamais de suppression de soi-même ni du dernier super admin. R-D10 Aucune donnée personnelle dans le texte de la popup pour les victimes : « la fiche V-000123 » (identifiant opaque) plutôt que le nom, sauf choix explicite de l'utilisateur de voir le nom.

## 3. Implémentation
Trait Livewire :
```php
trait ConfirmsDeletion
{
    public function demanderSuppression(string $ulid): void
    {
        $m = $this->modelClass()::where('ulid', $ulid)->firstOrFail();
        $this->authorize('delete', $m);
        $impact = method_exists($m, 'impactSuppression') ? $m->impactSuppression() : null;
        $this->dispatch('confirm-delete', ulid: $ulid, titre: $this->libelleSuppression($m),
            texte: $this->texteSuppression($m, $impact), niveau: $this->niveauSuppression($m), motAttendu: $m->motDeConfirmation());
    }
    public function supprimer(string $ulid): void
    {
        $m = $this->modelClass()::where('ulid', $ulid)->firstOrFail();
        $this->authorize('delete', $m);
        if ($this->niveauSuppression($m) === 3) { abort_unless(session('auth.password_confirmed_at', 0) > now()->subMinutes(15)->timestamp, 423); }
        DB::transaction(fn () => $m->delete());                   // SoftDeletes
        activity('suppression')->performedOn($m)->causedBy(auth()->user())->withProperties(['niveau' => $this->niveauSuppression($m)])->log('supprime');
        $this->dispatch('toast', type:'success', message:'Élément supprimé.', undo: $m->ulid);
        $this->dispatch('crud:saved');
    }
    public function restaurer(string $ulid): void { /* withTrashed()->where ulid ; authorize('restore') ; restore() ; activity('restauration') */ }
}
```
JS (SweetAlert2, `resources/js/confirm.js`) :
```js
import Swal from 'sweetalert2';
window.addEventListener('confirm-delete', async ({ detail }) => {
  const d = Array.isArray(detail) ? detail[0] : detail;
  const opts = { icon: 'warning', title: d.titre, text: d.texte, showCancelButton: true, focusCancel: true,
    confirmButtonText: 'Supprimer', cancelButtonText: 'Annuler', reverseButtons: true,
    customClass: { confirmButton: 'bp-btn bp-btn--danger', cancelButton: 'bp-btn bp-btn--ghost' }, buttonsStyling: false };
  if (d.niveau >= 2) Object.assign(opts, { input: 'checkbox', inputPlaceholder: 'Je comprends les conséquences',
    inputValidator: v => !v && 'Cochez la case pour continuer.' });
  if (d.niveau === 3) Object.assign(opts, { input: 'text', inputLabel: `Saisissez « ${d.motAttendu} » pour confirmer`,
    inputValidator: v => v !== d.motAttendu && 'Le texte saisi ne correspond pas.' });
  const r = await Swal.fire(opts);
  if (r.isConfirmed) Livewire.dispatch('executer-suppression', { ulid: d.ulid });
});
```
Niveau 3 : après saisie du mot, si le mot de passe n'est pas confirmé récemment, rediriger vers `password.confirm` (retour `intended`) ou ouvrir une seconde popup à champ mot de passe qui appelle `POST /confirmer-mot-de-passe` ; le serveur pose `auth.password_confirmed_at`.

## 4. Annulation
Toast « Élément supprimé » avec bouton **Annuler** pendant 30 s -> `restaurer(ulid)`. Ensuite, restauration via écran « Corbeille » (admin) : liste des éléments supprimés (type, date, auteur), actions Restaurer / Supprimer définitivement (S).

## 5. Journalisation
`activity('suppression')` : acteur, sujet (type + ulid), niveau, date, IP tronquée ; **jamais** le contenu supprimé. Restauration et purge : `restauration`, `purge`. Consultable dans `admin/journal`.

## 6. Données sensibles et conformité
Suppression d'une victime : cas et suivis archivés ; données nominatives **anonymisées** à la purge (nom -> « Supprimée », champs vidés) pour préserver les statistiques agrégées ; durée de rétention à valider avec le client (question ouverte). Demande d'effacement : procédure admin documentée (N3 + trace).

## 7. Critères d'acceptation
- [ ] Aucune route de suppression en GET ; `DELETE`/Livewire seulement.
- [ ] Anonyme/pair non autorisé : 302/403 ; aucune ligne modifiée.
- [ ] Focus initial sur Annuler ; Échap annule ; lecteur d'écran annonce titre et texte.
- [ ] N3 : sans mot, sans mot de passe récent ou avec mot incorrect -> aucune suppression (test).
- [ ] `deleted_at` renseigné, entrée de journal créée, restauration possible 30 s et via corbeille.
- [ ] Objet utilisé par d'autres : suppression refusée avec message clair.

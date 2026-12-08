# Toasts SweetAlert2

> **Mise à jour 2026-12-07** : API Livewire 4 (`interceptRequest`), SweetAlert2 en ESM sans injection de style. Voir [DECISIONS.md](DECISIONS.md).

SweetAlert2 sert aux **toasts** (non bloquants) et aux **confirmations** (voir MODAL_DELETE_POPUP_WARNING). Package npm `sweetalert2` (importé par Vite, pas de CDN). Un seul module `resources/js/toast.js`.

## 1. Règles
R-T1 Types : `success`, `error`, `warning`, `info`. R-T2 Position : `top-end` desktop/tablette ; `bottom` sur mobile < 640 px (zone du pouce, hors barre d'action fixe). R-T3 Durées : success 4 s, info 5 s, warning 7 s, **error persistant** jusqu'à fermeture (ou 10 s si non bloquant) ; barre de progression ; **pause au survol et au focus** ; avec `prefers-reduced-motion`, la durée reste identique mais sans animation (ni entrée/sortie, ni barre de progression). R-T4 Un toast = une phrase courte (≤ 120 car.) en français, verbe d'action au passé (« Cas enregistré. »), aucune donnée personnelle. R-T5 Maximum 3 toasts empilés, le plus ancien est fermé. R-T6 Bouton de fermeture avec `aria-label="Fermer la notification"`. R-T7 Ne remplace jamais les erreurs de champ (celles-ci restent sous les champs). R-T8 Couleurs : tokens (succès `--leaf`, erreur `--red`, avertissement `--flame`, info `--sky`) ; contraste AA ; icône + texte.

## 2. Accessibilité
SweetAlert2 pose `role="alert"` + `aria-live` sur le toast. Configuration à respecter : `success`/`info` -> `role="status"` + `aria-live="polite"` ; `error`/`warning` -> `role="alert"` + `aria-live="assertive"`. Le focus **ne bouge pas** (comportement natif d'un toast SweetAlert2 ; ne pas passer `focusConfirm`/`returnFocus`, ces options déclenchent un avertissement en console) : un toast n'interrompt pas la saisie. Cible de fermeture ≥ 24 px. Texte non seulement coloré. Le conteneur est ajouté une fois (`.bp-toast-container`) au début de `<body>`, hors du `<main>` replacé par `wire:navigate` (`data-persist`/`@persist('toasts')`).

## 3. Module
```js
// resources/js/toast.js
import Swal from 'sweetalert2';

const colors = { success: 'var(--leaf)', error: 'var(--red)', warning: 'var(--flame)', info: 'var(--sky)' };
const durations = { success: 4000, info: 5000, warning: 7000, error: 0 };
const mobile = () => window.matchMedia('(max-width: 639px)').matches;

export function toast({ type = 'info', message, title = null }) {
  const live = (type === 'error' || type === 'warning');
  Swal.fire({
    toast: true, icon: type, title: title ?? message, text: title ? message : undefined,
    position: mobile() ? 'bottom' : 'top-end',
    showConfirmButton: false, showCloseButton: true, closeButtonHtml: '<span aria-hidden="true">&times;</span>',
    timer: durations[type] || undefined, timerProgressBar: !!durations[type],
    didOpen: (el) => {
      el.setAttribute('role', live ? 'alert' : 'status');
      el.setAttribute('aria-live', live ? 'assertive' : 'polite');
      el.querySelector('.swal2-close')?.setAttribute('aria-label', 'Fermer la notification');
      el.addEventListener('mouseenter', Swal.stopTimer); el.addEventListener('mouseleave', Swal.resumeTimer);
      el.addEventListener('focusin', Swal.stopTimer);   el.addEventListener('focusout', Swal.resumeTimer);
    },
    customClass: { popup: 'bp-toast bp-toast--' + type, container: 'bp-toast-container' },
    scrollbarPadding: false,   // focusConfirm/returnFocus/heightAuto : inutiles pour un toast (avertissements SweetAlert2 11.26)
  });
}
document.addEventListener('livewire:init', () => {
  Livewire.on('toast', (e) => toast(Array.isArray(e) ? e[0] : e));
});
window.addEventListener('toast', (e) => toast(e.detail));   // pour Alpine/JS
```
Note : un seul toast SweetAlert2 est actif à la fois par défaut ; pour empiler (R-T5), utiliser un file d'attente légère (`queue.push`) qui affiche à tour de rôle, ou `Swal.mixin` avec instances ; l'option minimale acceptée est la **file séquentielle**.

## 4. Émission depuis Livewire
```php
// Trait app/Livewire/Concerns/Toasts.php
trait Toasts {
    protected function toast(string $type, string $message): void { $this->dispatch('toast', type: $type, message: $message); }
    protected function flashToast(string $type, string $message): void { session()->flash('toast', compact('type','message')); }
}
// Usage
$this->toast('success', 'Cas enregistré.');
// Avant redirection (wire:navigate) : flashToast puis $this->redirectRoute(..., navigate: true)
```
Layout : `@if(session('toast')) <script nonce>…</script>` remplacé par un attribut `data-toast="{{ json_encode(session('toast')) }}"` sur `<body>` lu au `livewire:navigated` (compatible CSP et `wire:navigate`). Erreurs serveur : handler Livewire `Livewire.hook('request', ({fail}) => fail(({status}) => { if (status===419) toast({type:'warning', message:'Session expirée, reconnexion nécessaire.'}); if (status>=500) toast({type:'error', message:'Une erreur est survenue. Réf. …'}); }))`.

## 5. Catalogue de messages (à utiliser tels quels)
| Cas | Type | Message |
|---|---|---|
| Création | success | « {Objet} créé. » |
| Modification | success | « Modifications enregistrées. » |
| Suppression (logique) | success | « {Objet} supprimé. » + action « Annuler » (30 s) |
| Validation échouée | warning | « Veuillez corriger les champs signalés. » |
| Droit manquant | error | « Vous n'avez pas l'autorisation d'effectuer cette action. » |
| Réseau | error | « Connexion perdue. Réessayez. » |
| Export prêt | info | « Votre export est prêt. » |
| Session | warning | « Votre session expire dans 1 minute. » + « Prolonger » |

## 6. Critères d'acceptation
- [ ] Aucun `alert()` ni `confirm()` natif dans le code (grep).
- [ ] Lecteur d'écran : succès annoncé poliment, erreur immédiatement ; le focus reste dans le champ en cours.
- [ ] Toast survivant à `wire:navigate` (flash) sans doublon.
- [ ] Mobile 390 px : toast en bas, largeur ≤ 100 % − 32 px, sans masquer le bouton d'action principal.
- [ ] `prefers-reduced-motion` : animations d'entrée/sortie et barre de progression désactivées.

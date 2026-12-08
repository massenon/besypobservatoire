# Système de notifications

## 1. Principes
R-N1 Notifications Laravel (`Illuminate\Notifications`) canal `database` (centre de notifications) + `mail` (selon préférences) ; file `database` ou Redis (`ShouldQueue`). R-N2 **Anonymisation** : le contenu d'une notification ne contient jamais identité de victime, récit, orientation, téléphone ; uniquement un type, un numéro de cas (`CAS-2026-000123`) et un lien. R-N3 Le lien est une route protégée par Policy : cliquer sans droit = 404. R-N4 Les e-mails ne contiennent pas non plus de données de cas : « Un nouveau cas vous a été attribué. Connectez-vous pour le consulter. » R-N5 Journal : l'envoi n'est pas journalisé avec son contenu.

## 2. Catalogue des événements
| Code | Déclencheur | Destinataires | Canaux (défaut) | Texte (exemple) |
|---|---|---|---|---|
| `cas.declare` | pair déclare un cas | admins | base + mail (résumé quotidien) | « Nouveau cas CAS-2026-000123 déclaré. » |
| `cas.attribue` | admin (ré)attribue un cas | pair concerné | base + mail | « Le cas CAS-… vous a été attribué. » |
| `cas.clos` | clôture/réouverture | pair + admins | base | « Le cas CAS-… est clos. » |
| `suivi.ajoute` | suivi par un autre acteur | pair propriétaire | base | « Nouveau suivi sur CAS-… » |
| `compte.inscription` | inscription vérifiée | admins | base + mail | « Une inscription attend votre approbation. » |
| `compte.approuve` / `refuse` | décision admin | pair | mail + base | « Votre compte est actif. » |
| `securite.connexion` | connexion depuis nouvel appareil, verrouillage, 2FA modifiée | utilisateur | mail (non désactivable) | « Nouvelle connexion à votre compte. » |
| `export.pret` | export terminé | demandeur | base + toast | « Votre export est prêt (15 min). » |
| `chat.message` (v2) | nouveau message | destinataire | base | « Nouveau message. » |
Les notifications de sécurité ne peuvent pas être désactivées.

## 3. Modèle et classes
Table `notifications` (standard : uuid, type, notifiable, `data` JSON, `read_at`). `data` = `{ "code": "cas.attribue", "titre": "...", "cas_numero": "CAS-…", "url": "/pair/cas/<uuid>" }`. Classe :
```php
class CasAttribue extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public Cas $cas) {}
    public function via(User $u): array { return $u->canaux('cas.attribue'); }   // lit preferences_notifications
    public function toDatabase(User $u): array
    {
        return ['code' => 'cas.attribue', 'titre' => 'Un cas vous a été attribué',
                'cas_numero' => $this->cas->numero, 'url' => route('pair.cas.show', $this->cas)];
    }
    public function toMail(User $u): MailMessage
    {
        return (new MailMessage)->subject('Un cas vous a été attribué')
            ->line('Connectez-vous pour le consulter.')->action('Ouvrir', route('pair.cas.show', $this->cas));
    }
}
```
Préférences : table `preferences_notifications` (user_id, code, base bool, mail bool) ; défauts dans `config/besypo.php`. Écran `Shared\Notifications\Preferences` (interrupteurs `role="switch"`, un par code non obligatoire).

## 4. Temps réel
Niveau 1 (v1, sans serveur WebSocket) : cloche `Shared\Notifications\Cloche` avec `wire:poll.30s.visible` (ne sonde que si l'onglet est visible) ; requête légère `unreadNotifications()->count()` indexée `(notifiable_id, read_at)`. Niveau 2 (option, si charge ou besoin de réactivité) : **Laravel Reverb** + Echo, canal privé `App.Models.User.{id}` ; l'événement `NotificationSent` déclenche `$refresh` sur la cloche ; polling conservé en secours à 120 s. Le toast d'information n'apparaît que pour les événements « mon cas » (pas à chaque polling). Aucune donnée métier dans le payload broadcast.

## 5. Centre de notifications (`/notifications`)
Page structure STRICT : en-tête (h1 « Notifications »), KPI (non lues, aujourd'hui), barre d'outils (filtre Tous / Non lues / par type, « Tout marquer comme lu »), liste paginée 20, états vides. Chaque élément : icône, titre, date relative (`<time datetime>`), pastille « non lue » avec texte masqué pour lecteurs d'écran, lien. Actions : marquer lu/non lu, supprimer (logique, sans confirmation car réversible par toast « Annuler »). Cloche : badge (« 9+ »), `aria-label="Notifications, 3 non lues"`, panneau déroulant des 5 dernières, lien « Tout voir ». Ouverture d'une notification = marque lu puis navigation `wire:navigate`.

## 6. E-mails
Gabarit unique Markdown Laravel personnalisé aux tokens (bande spectre, bouton violet), texte en français, pas d'images externes de suivi, pas de lien de désabonnement pour la sécurité. Expéditeur configuré via `.env` (valeur non secrète en doc). Envoi en file ; 3 essais, `backoff [60, 300, 900]`. Résumé quotidien des nouveaux cas pour les admins (commande planifiée 08:00).

## 7. Rétention
Lues : suppression à 90 jours ; non lues : 180 jours (`php artisan model:prune` planifié). Aucune notification ne survit à la suppression définitive de son utilisateur.

## 8. Critères d'acceptation
- [ ] Grep des `toDatabase/toMail` : aucun accès à `victime->nom/prenom/recit`.
- [ ] Cloche mise à jour ≤ 30 s (polling) ; compteur exact après lecture.
- [ ] Désactiver `cas.clos` dans les préférences stoppe base et mail ; `securite.*` reste actif.
- [ ] Lien d'une notification d'un autre pair -> 404.
- [ ] Cloche et centre pilotables au clavier ; annonce `aria-live="polite"` du nouveau compteur.

## [1.1.0] - 2026-11-27

### Ajouté
- **Anti-doublon d'inscription (`EventFrontDb`, `FrontendController`, `install.sql`)** : Vérification applicative (`hasAlreadyRegistered()`) et contrainte SQL unique (`idx_news_email` sur `id_news, email`) empêchant une même adresse e-mail de s'inscrire plusieurs fois au même évènement.
- **Traductions frontend (`FrontendController`)** : Prise en charge de la clé `event_places_unlimited` pour l'affichage des places illimitées et utilisation dynamique du nom de l'entreprise (`company.name`) comme expéditeur de l'e-mail de confirmation visiteur.

### Modifié
- **Architecture & Autoload (`Boot.php`)** : Isolation des enregistrements de hooks Backend et Frontend selon le contrôleur de base chargé (`App\Backend\Controller\BaseController` vs `App\Frontend\Controller\BaseController`), supprimant toute erreur d'initialisation en administration.
- **Gestion des traductions (`FrontendController`)** : Suppression du rechargement manuel de `fr.conf` au profit du chargement natif orchestré par `BaseController::initTranslations()`, permettant au thème actif de surcharger les libellés du plugin.
- **Résilience de l'inscription (`FrontendController`)** : Encapsulation de `sendNotificationEmails()` dans un bloc `try/catch` avec journalisation afin de garantir le retour JSON de confirmation même en cas d'indisponibilité temporaire du serveur SMTP.

### Corrigé
- **Authentification SMTP (`FrontendController`)** : Déchiffrement automatique du paramètre `set_password` via `Magepattern\Component\Security\CryptTool::decrypt()` avant l'instanciation de `MailTool` (compatibilité Magix CMS 4.0.2+ / Magepattern 3.1.0).
- **Vues & Contrôleur Admin (`BackendController`, `EventAdminDb`)** : Correction du contexte Smarty (`'admin'` au lieu de `'Eventregistration'`), routage explicite des actions par liste blanche (`match`), vérification HTTP `POST` sur `saveConfig()` et `delete()`, régénération du jeton CSRF lors de la suppression AJAX d'un participant et ajout de `'registration_enabled' => 0` dans le repli de `getEventConfig()`.
- **Sécurité des e-mails (`FrontendController`)** : Assainissement RFC 2822 des noms dans les en-têtes `From` et remplacement sécurisé de `%s` (`str_replace`) dans le contenu de confirmation visiteur.
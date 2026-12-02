# Cotatrans : suivi de mission

Fichier de reprise : à lire en premier après toute interruption.

## Étape 0 : audit (2 décembre 2026)

- Lecture du code, des routes, des modèles, des actions de réservation et de paiement, de Filament, des e-mails et du gabarit public.
- Comparaison avec Mondialito Sports (Web Push, PWA, journal des e-mails, droits centralisés, anti double clic, paiement SasPay).
- Résultat : `docs/AUDIT.md` (constats, gravité, preuves, plan en lots).
- Aucun fichier du code modifié. Aucun test lancé. Aucune action sur le site en ligne.
- En attente de vos décisions (voir la section 8 de l'audit), notamment le mode de paiement.

## Décisions du propriétaire (2 décembre 2026)

- **Remboursement (règle confirmée) :** le voyage est maintenu si au moins 50 % des places sont vendues. Sinon il est annulé et tout le monde est remboursé. En dehors de ce cas, aucun remboursement. Le seuil, la date limite de décision et le moment où le client est prévenu restent à fixer (voir le lot Annulation).
- **Carte du suivi chauffeur :** OpenStreetMap (gratuit), avec lien vers Google Maps ou Waze.
- **Paiement :** SasPay est choisi, avec la possibilité de basculer à tout moment vers l'ancien mode (lien Wave + capture + validation manuelle), car SasPay peut avoir des problèmes. Le bascule se règle dans l'administration, comme dans Mondialito (sans clé SasPay, l'ancien parcours reste actif).
- **Organisateurs :** l'argument de vente est que les organisateurs gagnent en public, car des participants abandonnent à cause d'un mauvais transport que Cotatrans corrige. Aucune commission n'est encore fixée.

## Lot 1 : journal d'audit, protection des administrateurs, double authentification (2 décembre 2026)

**Ce qui a changé**
- Journal d'audit (table `journal_audit`, lecture seule dans l'administration, menu Plateforme > Journal d'audit) : qui, quoi, quand, pourquoi, adresse IP. Il enregistre : paiement validé, paiement refusé (avec le motif), réservation annulée par un administrateur, changement de rôle ou d'état d'un compte, changement de mot de passe. Aucun mot de passe, clé ou capture n'y est écrit.
- Protection côté serveur : on ne change pas son propre rôle, on ne se désactive pas soi-même, on ne retire jamais le dernier administrateur actif (ni par modification, ni par anonymisation de son compte).
- Double authentification des administrateurs par application (Google Authenticator, etc.) avec codes de secours, à configurer dans « Mon profil » de l'administration. Elle est facultative tant que `ADMIN_2FA_OBLIGATOIRE=false`.
- Migration : 2026_12_02_100000 (ajouts seulement). Retour en arrière : `php artisan migrate:rollback --step=1`.

**Tests** : 103 sur 103 passent (10 nouveaux dans `tests/Feature/Lot1AuditEtAdminsTest.php`).

**Limites honnêtes**
- Pest n'a pas pu être installé ici (le dépôt de paquets est bloqué dans mon environnement). Les nouveaux tests sont écrits dans le même format que les existants. Pour installer Pest vous-même : `composer require pestphp/pest pestphp/pest-plugin-laravel --dev -W`.
- La double authentification n'est pas rendue obligatoire pour ne bloquer aucun compte : chaque administrateur doit d'abord la configurer, puis on met `ADMIN_2FA_OBLIGATOIRE=true`.
- Le parcours visuel de configuration de la double authentification n'a pas été vérifié dans un navigateur.

**À faire de votre côté**
1. Mettre à jour le serveur (voir DEPLOIEMENT.md), puis `php artisan migrate`.
2. Vous connecter à /admin, ouvrir « Mon profil » et activer la double authentification. Notez les codes de secours.
3. Puis ajouter `ADMIN_2FA_OBLIGATOIRE=true` dans le `.env` du serveur.

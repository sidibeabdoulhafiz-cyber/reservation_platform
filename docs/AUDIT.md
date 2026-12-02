# Audit de Cotatrans

Date : 2 décembre 2026. Dépôt : `reservation_platform` (commit `35b42aa`).
Méthode : lecture du code uniquement. **Rien n'a été modifié, rien n'a été lancé** (ni tests, ni site en ligne).
Les contrôles visuels (téléphone 390 px, ordinateur 1280 et 1920 px) et les tests ne sont pas encore faits : ils viendront avec les lots.

Légende de gravité : **Critique** (à corriger avant d'encaisser de l'argent réel), **Haute**, **Moyenne**, **Basse**.

---

## 0. Ce qui est déjà bon (à préserver)

- Réservation : transaction + verrous sur le départ et les places (`CreateReservation.php:44-93`, `GererPlaces.php:46-60`) : pas de survente.
- Paiement : identifiant de transaction unique, empreinte SHA-256 de la capture unique, montant exact exigé, verrou sur la réservation (`SubmitPaymentProof.php:30-62`). Montants en entiers FCFA : pas de décimales approximatives.
- Captures de reçus sur disque privé, vues seulement par un administrateur (`CaptureController.php:13-19`).
- Validation du paiement et scan des billets : droits vérifiés côté serveur (`ValidatePayment.php:21`, `ScanBillet.php:27`, `Scanner.php:28`).
- En-têtes de sécurité de base (`EnTetesSecurite.php:17-26`), pas de cache des pages personnelles.
- Limitation des tentatives de connexion (`LoginRequest.php:63`), code e-mail à 6 chiffres déjà écrit (`CodeConnexion.php`), droit à l'effacement avec anonymisation (`SupprimerDonnees.php`).
- SEO déjà bien avancé : titres, descriptions, Open Graph, données structurées Event et Organization (`Create.php:384-415`, `site.blade.php:22-72`), sitemap, robots.txt.
- Barre d'onglets mobile déjà présente (`site.blade.php:654`), manifeste PWA présent (`public/manifest.webmanifest`).
- Rappels la veille et au départ par e-mail (`routes/console.php:11`, `EnvoyerRappels.php`).

Important : le paiement actuel n'est **pas une API Wave**. Le client paie via un lien Wave, puis envoie une capture du reçu, et un administrateur la valide à la main. Il n'y a donc ni webhook ni signature à vérifier aujourd'hui (voir S1).

---

## 1. Sécurité

| # | Gravité | Constat | Preuve | Correction proposée |
|---|---|---|---|---|
| S1 | **Critique** | Le billet est délivré sur la base d'une **capture d'écran** déclarée par le client. Une capture truquée, ou un identifiant de transaction inventé, passe tant que l'administrateur ne détecte pas la fraude. Aucune vérification automatique auprès de Wave ou d'un prestataire. | `SubmitPaymentProof.php:56-73`, `ValidatePayment.php:19-87` | Décision métier : (a) garder la validation manuelle, avec un journal d'audit et une double vérification des gros montants ; (b) passer à un prestataire avec vérification serveur et webhook signé. Mondialito l'a fait avec SasPay (`docs/GUIDE_PAIEMENTS_FRAIS.md`, `app/Services/SasPay.php`). Je ne peux pas dire si SasPay convient à Cotatrans sans votre accord et sans lire sa documentation. |
| S2 | **Haute** | **Pas de double authentification** pour les administrateurs. Un mot de passe volé donne accès aux paiements, aux utilisateurs et aux captures. | `AdminPanelProvider.php:24-63` (aucune option d'authentification multifacteur) | Activer l'authentification par application (TOTP) de Filament pour le rôle admin, avec codes de secours. |
| S3 | **Haute** | **Aucun journal d'audit** : qui a validé ou refusé un paiement, changé un rôle, désactivé un compte, modifié un prix. Seuls `verifie_par` et `verifie_at` existent sur le paiement. | Recherche « audit » dans `app/` et `database/` : aucun résultat. `UserResource.php:35-48` (rôle et mot de passe modifiables sans trace) | Table `journal_audit` (qui, quoi, quand, pourquoi, IP), alimentée par les actions sensibles ; page en lecture seule dans l'administration. Reprendre l'idée de `JournalCompetition` de Mondialito. |
| S4 | **Haute** | Un administrateur peut **changer son propre rôle** ou celui du dernier administrateur, et il n'existe aucune protection « dernier admin ». | `UserResource.php:38-44` (liste de rôles modifiable sur tout compte). Seule l'auto-désactivation est bloquée (ligne 69). | Interdire de modifier son propre rôle et de retirer le dernier administrateur, côté serveur (policy), pas seulement dans le formulaire. |
| S5 | **Moyenne** | **Mot de passe oublié** : la réponse diffère selon que le compte existe (message de succès ou erreur), donc on peut deviner quels e-mails sont inscrits. La route n'a pas de limitation propre. | `PasswordResetLinkController.php:40-43`, `routes/auth.php:28` | Toujours la même réponse neutre, et `throttle` sur la route. |
| S6 | **Moyenne** | **L'inscription révèle les comptes existants** (« Un compte existe déjà avec cet e-mail ») et **n'est pas limitée** : un robot peut créer des comptes sans fin depuis la page événement. | `Create.php:344`, `Create.php:350-360`, `routes/auth.php:15-18` | Limiter par adresse IP, champ piège anti-robot (déjà utilisé sur le contact, `EnvoieMessage.php:17`), réponse neutre. |
| S7 | **Moyenne** | **E-mail non vérifié** : `User` n'impose pas la vérification. Le code à 6 chiffres existe mais est **désactivé par défaut** (`CODE_CONNEXION=false`). Un compte peut donc être créé avec l'e-mail de quelqu'un d'autre. | `User.php:18`, `RegisteredUserController.php:51-55`, `Create.php:359-360`, `.env.example` (`CODE_CONNEXION=false`) | Vérifier l'e-mail avant tout accès aux billets et paiements ; confirmer que `CODE_CONNEXION=true` est bien actif en production (`VerifierProduction` peut le contrôler). |
| S8 | **Moyenne** | **Doublon de réservation possible** : un double clic rapide (ou deux onglets) peut créer deux réservations « à payer ». Le décompte sous verrou ne protège pas contre deux requêtes simultanées quand il n'y a encore aucune ligne à verrouiller. Aucune clé d'idempotence. | `CreateReservation.php:44-54`, `create.blade.php:289` (désactivation du bouton côté navigateur seulement) | Clé unique (verrou de cache ou clé d'idempotence par utilisateur + choix), test Pest de double envoi. Mondialito a `UneSeuleFois` (Lot 60). |
| S9 | **Moyenne** | **Captures de reçus conservées telles quelles** : pas de ré-encodage, donc les données de localisation (GPS) des photos restent dans le fichier. Type vérifié par la règle `image` seulement. | `SubmitPaymentProof.php:70`, `Suivi.php:80` | Ré-encoder l'image (suppression des métadonnées), limite de dimensions, nom de fichier généré. |
| S10 | **Moyenne** | **Pas de Content-Security-Policy**. Le site charge des polices Google et des scripts en ligne. | `EnTetesSecurite.php:17-22` (pas de CSP) | CSP progressive (d'abord en mode rapport), après avoir sorti le CSS et le JS en fichiers. |
| S11 | **Moyenne** | **Pas de suppression d'un compte depuis l'administration** (ni anonymisation par l'administrateur). Le client peut anonymiser le sien, l'administrateur non. | `UserResource.php:85` (seulement `EditAction`) | Action « Anonymiser / supprimer » avec garde-fous (jamais soi-même, jamais le dernier administrateur). Réutiliser `SupprimerDonnees`. |
| S12 | **Basse** | `.env.example` livre `APP_ENV=local` et `APP_DEBUG=true` : si copié tel quel en production, les erreurs détaillées sont visibles. | `.env.example:2-4`. Un `.env.production.example` et la commande `VerifierProduction` existent déjà. | Lancer `VerifierProduction` avant chaque mise en ligne et l'ajouter au guide. |
| S13 | **Basse** | Deux contrôles de rôle en doublon (`IsAdmin` jamais utilisé dans `web.php`). | `IsAdmin.php`, `bootstrap/app.php:18` | Supprimer ou centraliser dans des « gates » (comme Mondialito Lot 60). |

À noter : aucun secret n'a été trouvé dans le dépôt (le `.env` n'est pas versionné). Je n'ai affiché aucune clé.

---

## 2. Ergonomie

### Back-office (Filament)

| # | Gravité | Constat | Preuve | Correction |
|---|---|---|---|---|
| E1 | Moyenne | Pas de colonne « Créé le » partout, pas de « Modifié le », **pas de filtre Période**. Les utilisateurs n'ont aucune date. | `UserResource.php:55-66` ; seuls des `SelectFilter` existent (`PaiementResource.php:77`). Paiements : pas de colonnes « payé le » et « vérifié le » dans la liste. | Colonnes de dates et filtre Période sur chaque liste. |
| E2 | Moyenne | **Pas de fiche utilisateur complète** (identité, réservations, paiements, sécurité). | `ManageUsers` : liste + édition simple. | Page de consultation, comme dans l'inventaire de Mondialito. |
| E3 | Moyenne | **Formulaires de programmation lourds** : date et heure ne sont pas pré-remplies depuis l'événement, pas de duplication d'arrêt, pas de « Copier depuis un événement précédent », pas d'autocomplétion des lieux. | `DepartResource.php:40-110`, `DepartsRelationManager.php` | Lot dédié « formulaires intelligents » (section 4 de votre cahier). |
| E4 | Moyenne | Images : seul l'événement et la bannière ont un envoi avec recadrage. **Véhicules sans photo**, pas de carrousel ni d'actualités. | `VehiculeResource.php:36-42`, `Settings.php:149` | Envoi, recadrage et compression sur véhicules et chauffeurs. |
| E5 | Basse | Tableau de bord présent (ventes, revenus, prochains départs) mais **pas de taux de remplissage par véhicule**. | `app/Filament/Widgets/*` | Ajouter le widget. |
| E6 | Moyenne | **Pas d'export PDF ou tableur** (liste des passagers par véhicule, feuille de route). | Aucun export dans `app/Filament`. | Exports PDF et Excel. |

### Espace public et client

| # | Gravité | Constat | Preuve | Correction |
|---|---|---|---|---|
| E7 | Moyenne | **Navigation ordinateur** : les onglets sont masqués sous 860 px, et sur ordinateur il n'y a pas de menu « Plus » calculé selon la largeur ; risque de retour à la ligne si on ajoute des onglets. À vérifier visuellement. | `site.blade.php:157-178`, `:503` | Mesurer la largeur disponible et basculer vers « Plus » ; test Playwright à 1280 et 1920 px. |
| E8 | Moyenne | **Icônes** : un composant `ico` existe, mais je n'ai pas vérifié qu'il y a bien une icône par onglet et par action dans le même style. | `components/ico.blade.php` | Vérification visuelle dans le Lot 1. |
| E9 | Basse | Le suivi d'un trajet par le client (chauffeur en route, arrivé) n'existe pas. | Aucune notion de statut de trajet dans `Depart.php`. | Lot « suivi du jour J ». |

### Chauffeur

| # | Gravité | Constat | Preuve | Correction |
|---|---|---|---|---|
| E10 | **Haute** (fonction absente) | **L'espace chauffeur n'existe pas.** Il n'y a que trois rôles : client, contrôleur, admin. Le chauffeur est un simple texte (nom et téléphone) sur le véhicule. Pas d'inscription chauffeur, pas de documents, pas de suivi, pas de boutons « Je suis parti » / « Arrivé ». | `UserRole.php:7-11`, `Vehicule.php:11`, `VehiculeResource.php:39-40` | Nouveau rôle `chauffeur`, table des chauffeurs et des documents, espace dédié qui **ne montre jamais les montants**. Gros chantier : plusieurs lots. |

### Contrôleur

| # | Gravité | Constat | Preuve | Correction |
|---|---|---|---|---|
| E11 | **Haute** | **Le scan ne vérifie pas le véhicule ni la date.** Un billet valide pour un autre départ est accepté à n'importe quel moment. | `ScanBillet.php:33-37` (recherche par numéro seulement), `Scanner.php:31-39` (le contrôleur ne choisit pas de départ) | Le contrôleur choisit son départ ; le billet doit correspondre au départ et à la date. |
| E12 | Moyenne | Pas de liste des passagers à bord, pas de mode réseau faible (pas de file d'attente locale). | `scanner.blade.php`, pas de service worker. | Liste « à bord / attendus », file locale rejouée au retour du réseau. |
| E13 | Bonne nouvelle | Le scan par caméra existe déjà. | `scanner.blade.php:105` | À conserver. |

---

## 3. Marketing et acquisition de clients

| # | Gravité | Constat | Preuve | Correction |
|---|---|---|---|---|
| M1 | Moyenne | Un formulaire pour organisateurs **existe déjà** (événement, date, lieu, nombre de participants, message) et arrive dans l'administration, mais il ne s'appelle pas « devis », n'a pas de budget ni de type de trajet (aller simple ou aller-retour), et **aucun bouton « Demander un devis » n'est visible en permanence** sur l'accueil. | `Organisateurs.php:14-58`, `routes/web.php:23` | Renommer et enrichir en vrai formulaire de devis, bouton toujours visible, suivi du statut de chaque demande, conversion mesurée. |
| M2 | Moyenne | Pas de **bouton WhatsApp** de partage par trajet avec message prêt ; un lien WhatsApp flottant existe (`.wa-float`). | `site.blade.php:436`, `components/partage.blade.php` | Vérifier le partage par trajet et l'aperçu WhatsApp/Facebook. |
| M3 | Moyenne | Une mesure Google Analytics 4 et un pixel Meta existent (activés par un réglage, chargés seulement après accord aux cookies), mais **aucun suivi des conversions** (réservation créée, devis envoyé) n'a été trouvé, et Google Analytics n'est pas l'option la plus respectueuse de la vie privée. | `site.blade.php:613-615` | Événements de conversion ; décision à prendre sur l'outil (voir section 8). |
| M4 | Moyenne | **Pas de pages par ville**, pas d'avis vérifiés, pas de codes promo, pas de parrainage, pas d'offre de groupe. | Aucune table correspondante dans `database/migrations`. | À prioriser avec vous (voir le plan). |
| M5 | Basse | SEO déjà bon (voir section 0). Reste : pages par ville, vitesse en 3G. | | |

---

## 4. Performance mobile

| # | Gravité | Constat | Preuve | Correction |
|---|---|---|---|---|
| P1 | Moyenne | **Tout le CSS est écrit dans le gabarit** (environ 390 lignes) : il est retéléchargé à chaque page, jamais mis en cache par le navigateur. | `site.blade.php:78-465` | Sortir le CSS dans un fichier versionné (mise en cache longue). |
| P2 | Moyenne | **Polices chargées depuis Google** : une requête externe qui bloque l'affichage sur réseau lent, et envoie l'adresse IP du visiteur à Google. | `site.blade.php:75-77` | Héberger la police sur le site (une seule graisse variable). |
| P3 | Basse | Pas de `vendor/` ni de dossier `public/build` dans le dépôt : l'application n'utilise pas Vite pour son interface (`package.json` a Vite mais le gabarit ne l'appelle pas). | `package.json`, `site.blade.php` (aucun `@vite`) | Soit retirer Vite, soit l'utiliser pour le CSS (lot P1). |
| P4 | À vérifier | Aucune page ne doit déborder de 360 à 1920 px : **non vérifié**. | `main { overflow-x: clip }` (`site.blade.php:192`) masque peut-être un débordement. | Script Playwright qui mesure le débordement réel (sans `clip`) sur toutes les pages. |

---

## 5. Notifications, PWA et e-mails

| # | Gravité | Constat | Preuve | Correction |
|---|---|---|---|---|
| N1 | **Haute** (fonction absente) | **Aucune notification Web Push** : pas de `sw.js`, pas de clés VAPID, pas de table d'abonnements, pas de cloche, pas de page « Alertes ». | `public/` (pas de `sw.js`), recherche « VAPID/webpush » : aucun résultat. | Reprendre le module de Mondialito (Lot 15 : `minishlink/web-push`, `Services/Push`, `sw.js`, tables d'abonnements et d'historique) et l'adapter. |
| N2 | Moyenne | **PWA incomplète** : manifeste présent mais **aucun service worker**, donc pas de page « Pas de connexion », pas de bouton « Installer l'application » ni d'explication iPhone. | `public/manifest.webmanifest`, aucun `serviceWorker` ni `beforeinstallprompt` dans `resources/` et `public/js` | Reprendre le Lot 69 de Mondialito : service worker prudent (aucune page en cache), `hors-ligne.html`. |
| N3 | Moyenne | **Aucun journal des e-mails** : en cas d'échec d'envoi, l'erreur est écrite dans le journal technique et on continue. Impossible de savoir à qui rien n'est parvenu. | `Notifier.php:71-76`. Pas de table de journal dans `database/migrations`. | Reprendre `EmailJournal` et l'écouteur `JournaliserEmail` de Mondialito (Lot 64), avec statut et cause. |
| N4 | Moyenne | **Il manque des e-mails** : changement d'horaire ou d'arrêt, annulation d'un départ, nouveaux événements. Existent : réservation créée, reçu reçu, billets confirmés, reçu refusé, rappels, code, contact. | `app/Mail/*` (9 classes) | Ajouter les e-mails manquants et leurs alertes push. |
| N5 | Basse | Envoi **immédiat** par défaut (`MAIL_EN_FILE=false`) : la page attend Brevo avant de répondre. | `.env.example`, `Notifier.php:73` | File d'attente en production, ou tâche planifiée. |

---

## 6. Tests

| # | Gravité | Constat | Preuve | Correction |
|---|---|---|---|---|
| T1 | Moyenne | Les tests existent (14 fichiers) mais sont écrits pour **PHPUnit**, pas Pest. Pest n'est pas dans les dépendances. | `composer.json` (pas de `pestphp/pest`), `tests/Feature/*` | Installer Pest (compatible avec les tests PHPUnit existants), puis écrire les nouveaux tests en Pest. |
| T2 | À vérifier | `composer.json` exige PHP 8.4 (`^8.4.0`) ; mon environnement a PHP 8.3. Il faudra installer les dépendances (`composer install`) pour lancer les tests. | `composer.json:8` | Je tente l'installation au premier lot. Sans PHP 8.4, certains tests pourraient ne pas pouvoir tourner ici : je vous le dirai franchement. |

---

## 7. Ce que je peux reprendre de Mondialito (adapté, pas tout)

| À reprendre | Où dans Mondialito | Pour Cotatrans |
|---|---|---|
| Web Push (VAPID, abonnements, historique, `sw.js`, boutons, iPhone) | `app/Services/Push`, Lot 15 | Alertes réservation, rappels, trajet |
| PWA prudente + page hors connexion | Lot 69, `public/sw.js`, `hors-ligne.html` | Installation, « Pas de connexion » |
| Journal des e-mails | `EmailJournal`, Lot 64 | Savoir ce qui est vraiment parti |
| Droits centralisés (policies, gates) | Lot 60 | Un seul endroit pour les droits |
| Anti double clic (`UneSeuleFois`) | Lot 60 | Réservations sans doublon |
| Paiement vérifié côté serveur (SasPay) | `Services/SasPay.php`, Lots 53, 55, 66 | **Seulement si vous décidez de quitter la validation manuelle** |
| Guide d'administration pour non-technicien | `docs/GUIDE_ADMINISTRATION.md` | Base du guide Cotatrans |
| Champ image avec recadrage et nettoyage | `ChampImage`, `NettoieImages` | Photos de véhicules, chauffeurs |

À ne pas reprendre : tout le module sportif (tournois, classements, croisements), qui n'a aucun rapport avec le transport.

---

## 8. Décisions qui vous reviennent (je ne les prends pas à votre place)

1. **Paiement** : garder « lien Wave + capture + validation manuelle », ou passer à un prestataire avec vérification automatique (SasPay, comme Mondialito) ? C'est la décision la plus importante pour la sécurité (S1).
2. **Règles d'annulation et de remboursement** : délais, pourcentages (aujourd'hui seulement l'annulation d'une réservation « à payer »).
3. **Commissions et prix** pour les organisateurs (devis).
4. **Textes légaux** : conditions de vente et de transport, mentions légales (la page de confidentialité existe).
5. **Carte du suivi chauffeur** : Google Maps (payant au-delà d'un quota gratuit) ou OpenStreetMap (gratuit). Je recommande OpenStreetMap pour démarrer, avec un lien « Ouvrir dans Google Maps / Waze » sans coût.
6. **Mesure d'audience** : outil à choisir.

---

## 9. Plan proposé (lots courts)

Ordre pensé pour **protéger l'argent d'abord**, puis rendre le site plus facile, puis attirer des clients.

| Lot | Contenu | Pourquoi d'abord |
|---|---|---|
| 1 | Pest + journal d'audit + protection du dernier administrateur + double authentification admin | Sécurité de base (S2, S3, S4, T1) |
| 2 | Authentification : mot de passe oublié neutre, limitation d'inscription, vérification d'e-mail, anti double clic | S5-S8 |
| 3 | Captures nettoyées (GPS) + CSP + journal des e-mails | S9, S10, N3 |
| 4 | Scan : bon véhicule, bonne date, liste des passagers à bord | E11, E12 |
| 5 | PWA complète (service worker, hors connexion, bouton Installer) | N2 |
| 6 | Web Push (clés, abonnements, cloche, page Alertes, réglages admin) | N1 |
| 7 | Performance : CSS en fichier, police hébergée, vérification de débordement | P1-P4 |
| 8 | Devis organisateurs (formulaire enrichi, bouton permanent) + suivi des conversions | M1, M3 |
| 9 | Back-office : dates, filtres Période, fiche utilisateur, suppression sécurisée, exports | E1, E2, E6, S11 |
| 10 et suivants | Rôle chauffeur et son espace, formulaires intelligents, suivi du jour J, avis, codes promo, parrainage | E10, E3 |

Dépend de votre décision S1 : si vous choisissez un prestataire de paiement, un lot « Paiement » passe en tête.

---

## 10. Limites honnêtes de cet audit

- Lecture du code seulement : aucun test lancé, aucune page ouverte sur téléphone.
- Je n'ai pas lu les documentations de Wave, de Brevo ni de SasPay pour cet audit.
- Certaines vues (formulaires Livewire, Filament) n'ont été survolées que par leurs en-têtes ; des défauts peuvent encore se trouver dans les fichiers non cités.
- Le site en ligne n'a pas été touché.

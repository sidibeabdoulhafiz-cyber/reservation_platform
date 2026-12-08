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

## Lot 2 : authentification et doublons (2 décembre 2026)

**Ce qui a changé**
- Mot de passe oublié : la réponse est toujours la même, que le compte existe ou non (plus de moyen de deviner les e-mails inscrits). Limite : 5 demandes par minute.
- Inscription : 10 par heure et par adresse IP (page d'inscription et création de compte depuis la page d'un événement). Connexion : 30 essais par minute et par IP, en plus de la limite de 5 essais par e-mail déjà présente.
- Doublons de réservation : un verrou de 10 secondes par personne, et un second clic ou un rechargement dans les 2 minutes qui suivent renvoie la réservation déjà créée au lieu d'en créer une deuxième.
- Tests : 109 sur 109 passent (6 nouveaux dans `Lot2AuthentificationEtDoublonsTest.php`). Aucune migration.

**Limites honnêtes**
- Sur la page d'un événement, le message « Un compte existe déjà avec cet e-mail » reste affiché : il aide le client à se connecter, mais il révèle qu'une adresse est inscrite. Le risque est réduit par la limite à 10 par heure. Dites-moi si vous préférez un message neutre.
- La vérification obligatoire de l'e-mail dépend du code à 6 chiffres (`CODE_CONNEXION`). Il est actif par défaut en production (tout sauf `APP_ENV=local`). Vérifiez que le `.env` du serveur n'a pas `APP_ENV=local`.
- Le verrou anti-doublon utilise le cache : en production, `CACHE_STORE=database` convient.

## Lot 3 : captures nettoyées et journal des e-mails (2 décembre 2026)

**Ce qui a changé**
- Les captures de reçus sont ré-encodées en JPEG à l'envoi : la position GPS, l'appareil et la date de prise de vue disparaissent, les images sont réduites à 1800 px au maximum, le nom du fichier est généré (jamais celui du client). Un fichier qui n'est pas une vraie image est refusé. Les anciennes captures déjà stockées ne sont pas modifiées.
- Journal des e-mails (Administration > Plateforme > Journal des e-mails, lecture seule) : chaque e-mail accepté par Brevo est noté « Remis au service d'envoi », chaque refus est noté « Échec » avec la cause (les clés sont masquées). Le site n'affiche donc plus rien de faux quand Brevo refuse.
- Migration : 2026_12_02_110000 (ajout seulement). Retour en arrière : `php artisan migrate:rollback --step=1`.
- Tests : 115 sur 115 passent (6 nouveaux dans `Lot3CapturesEtEmailsTest.php`).

**Limites honnêtes**
- « Remis » veut dire accepté par Brevo, pas lu ni arrivé dans la boîte. Pour la livraison réelle, il faudra regarder le tableau de bord Brevo.
- Si `MAIL_EN_FILE=true`, un échec survenu plus tard dans la file d'attente n'est pas encore noté dans ce journal.
- La politique de sécurité de contenu (CSP) n'est pas encore ajoutée : elle demande d'abord de sortir le CSS et le JavaScript du gabarit (Lot performance), sinon elle casserait le site.

## Lot 4 : contrôle des billets, bon véhicule et bonne date (2 décembre 2026)

**Ce qui a changé**
- Le contrôleur choisit le départ qu'il contrôle (événement, véhicule, heure). S'il n'y en a qu'un seul en ce moment, il est choisi automatiquement.
- Un billet d'un autre départ est refusé avec le message « Ce billet est pour un autre départ : … ». Un départ hors période (plus de 12 h avant l'aller, ou plus de 24 h après le retour) ne peut pas être contrôlé. Un billet de transport ne peut pas être validé s'il n'y a aucun départ contrôlable.
- Liste des passagers du départ : « À bord » et « Attendu », avec le compteur, selon le sens (aller ou retour).
- Les billets d'entrée (sans transport) fonctionnent comme avant.
- Aucune migration. Tests : 121 sur 121 passent (6 nouveaux dans `Lot4ControleDepartTest.php`). Un ancien test a été adapté : il scannait un billet dont le départ était dans 3 jours, ce que la nouvelle règle refuse.

**Limites honnêtes**
- Le mode « réseau faible » (file locale rejouée au retour du réseau) n'est pas fait : il demande le service worker du Lot 5 et une file de scans à rejouer, avec le risque de valider deux fois un billet. Je le traiterai à part.
- La lecture caméra charge sa bibliothèque depuis `unpkg.com` ; hors connexion elle n'est pas disponible (la saisie du numéro reste possible). À héberger sur le site dans le lot performance.
- Pas vérifié visuellement sur un téléphone.

## Lot 5 : application installable et page « Pas de connexion » (2 décembre 2026)

**Ce qui a changé**
- Service worker (`public/sw.js`) prudent : aucune page n'est jamais gardée en cache, donc jamais de vieux horaires. Sans réseau, la page `public/hors-ligne.html` (« Pas de connexion », logo CotaTrans, bouton Réessayer, rechargement automatique au retour du réseau) s'affiche. Administration, réservations, billets, contrôle, captures, profil, connexion et envois de fichiers ne passent jamais par le cache. Seules les images, logos et icônes sont gardés.
- Bouton « Installer l'application » dans le pied de page, visible seulement quand l'installation est possible (Android et ordinateur : invite du navigateur). Sur iPhone (Safari), il ouvre une explication : Partager, puis « Sur l'écran d'accueil ». Caché si l'application est déjà installée.
- Manifeste enrichi (identifiant, catégories, raccourci « Événements »).
- Aucune migration. Tests : 126 sur 126 passent (5 nouveaux dans `Lot5PwaTest.php`).

**Limites honnêtes**
- Non vérifié dans un vrai navigateur : le comportement hors connexion, l'invite d'installation et la boîte d'explication iPhone ont été contrôlés par lecture et par tests de fichiers, pas sur un appareil.
- Le service worker ne fonctionne qu'en HTTPS (ou localhost) : il le sera sur cotatrans.com.
- L'icône d'onglet est déjà liée dans la page (`logo-icone.svg`), mais je n'ai pas encore refait les icônes de l'application.

## Lot 6 : vitesse mobile, styles en fichier (2 décembre 2026)

**Ce qui a changé**
- Les 387 lignes de styles écrites dans chaque page sont déplacées dans `public/css/cotatrans.css` (30 Ko), avec un numéro de version automatique : le navigateur les garde en cache au lieu de les retélécharger à chaque page, ce qui allège chaque page sur réseau 3G.
- Aucune migration. Tests : 126 sur 126 passent.

**Vérification visuelle (Chrome piloté par script, site local)** : 8 pages (accueil, connexion, inscription, page d'un événement, organisateurs, contact, mot de passe oublié, page hors connexion) mesurées à 360, 390, 1280 et 1920 px : **aucun débordement sur le côté** (mesure faite élément par élément, pas seulement la largeur de la page). La barre d'onglets du bas apparaît sur téléphone et disparaît sur ordinateur. Captures regardées : accueil et page d'un événement à 390 px, accueil à 1280 px. L'espace administration, l'espace chauffeur et les pages connectées (réservations, billets, contrôle) n'ont pas été mesurés.

**Limites honnêtes**
- La police « Outfit » est toujours chargée depuis Google Fonts : je n'ai pas pu télécharger le fichier de la police ici. À héberger sur le site plus tard (une demande externe en moins, et plus de transmission de l'adresse IP à Google).
- La bibliothèque de lecture des QR codes vient encore de `unpkg.com`.
- Le reste des styles écrits dans quelques pages (scanner, suivi, création de réservation, etc.) n'est pas encore sorti : ce sera fait avant d'ajouter une politique de sécurité de contenu.

## Lot 7 : demande de devis pour les organisateurs (2 décembre 2026)

**Ce qui a changé**
- Bouton « Demander un devis » toujours visible : dans l'en-tête sur ordinateur, dans la barre d'onglets du bas sur téléphone (onglet « Devis »), et dans l'écran d'accueil.
- La page « Organisateurs » devient une vraie page de devis : titre « Un meilleur transport, c'est plus de public à votre événement », explication de pourquoi (des participants renoncent à venir à cause d'un mauvais transport, que Cotatrans corrige), et deux nouvelles questions : type de trajet (aller et retour, aller seulement, à définir) et budget indicatif (facultatif). Elles apparaissent dans la fiche de la demande dans l'administration.
- Suivi des conversions : une demande de devis envoyée et une réservation créée sont envoyées à Google Analytics et au pixel Meta, **seulement si la personne a accepté la mesure d'audience** et seulement si vous avez saisi leurs identifiants dans Réglages. Les robots (champ piège rempli) ne comptent pas.
- Migration : 2026_12_02_120000 (ajout de 2 colonnes). Retour en arrière : `php artisan migrate:rollback --step=1`.
- Tests : 131 sur 131 passent (5 nouveaux dans `Lot7DevisTest.php`).

**Vérification visuelle** : à 360, 390, 1280 et 1920 px, aucun débordement ; sur ordinateur les textes de l'en-tête ne passent pas à la ligne ; sur téléphone la barre du bas montre Accueil, Événements, Devis, Connexion (ou Réservations et Compte une fois connecté).

**Limites honnêtes**
- Aucun prix ni commission n'est affiché ni promis : le devis est traité à la main par votre équipe, comme vous l'avez décidé (la commission reste à fixer).
- Le suivi des conversions n'est pas vérifié contre un vrai compte Google Analytics ou Meta (je n'ai pas vos identifiants).
- Le bouton « Devis » est ajouté en plus des onglets existants. Si vous préférez un menu plus court sur ordinateur, dites-le moi.

## Lot 8 — Dates, filtres « Période », fiche utilisateur, anonymisation

**Fait**
- Colonnes « Créé le » / « Modifié le » et filtre « Période » (du / au) sur utilisateurs, paiements, réservations, messages, événements, véhicules (`app/Filament/Support/Dates.php`).
- Paiements : « Envoyé le », « Payé le » et « Vérifié le », avec filtres de période.
- Utilisateurs : bouton « Fiche » (identité, dates, sécurité/2FA, activité) et action « Anonymiser » (motif obligatoire, journalisée ; impossible sur soi-même ou le dernier administrateur).
- Tests : `tests/Feature/Lot8DatesBackOfficeTest.php` ; suite complète : 140 tests verts.

**Limites honnêtes**
- Vérification visuelle Playwright de l'admin faite en local sans les assets Filament publiés (erreur JS locale `filamentSchema`) : à recontrôler sur le serveur après `php artisan filament:assets`.
- Pest non installable ici (Packagist refusé) : tests en PHPUnit.

**À faire par vous** : mise à jour serveur habituelle (`git pull`, `php artisan migrate --force`, `php artisan filament:assets`, vider le cache).

## Lot 9 — Règle des 50 % (maintien ou annulation + remboursements)

**Fait**
- Tâche `departs:evaluer-seuil` (toutes les 15 min) : 24 h avant le départ, si au moins 50 % des places sont payées le départ est maintenu ; sinon il est annulé, les places libérées, les billets annulés et chaque réservation payée est marquée « remboursement à faire » (journal d'audit + e-mail « Départ annulé »).
- Aucune somme n'est déplacée automatiquement : l'administrateur rembourse (Wave…) puis clique « Marquer remboursé » (journalisé). Filtre « Remboursement à faire » dans Réservations.
- Idempotent (un départ n'est évalué qu'une fois, un seul e-mail par client). Migration additive `2026_12_02_130000` (retour : `migrate:rollback --step=1`).
- Réglages `.env` : `SEUIL_MAINTIEN_POURCENT=50`, `SEUIL_EVALUATION_HEURES=24`.
- Tests : `Lot9SeuilMaintienTest` ; suite : 144 verts.

**Décisions à confirmer** : le délai de 24 h avant départ, et l'avertissement des clients à la réservation (texte légal à valider).

## Lot 10 — Espace conducteur

**Fait**
- Nouveau rôle « Conducteur » ; l'administrateur l'attribue à un compte et choisit le conducteur sur chaque départ (migration additive `2026_12_02_140000`, retour : `migrate:rollback --step=1`).
- Pages `/conducteur` (mes trajets) et `/conducteur/departs/{id}` : places payées / total, arrêts avec heure et nombre de passagers, liens carte OpenStreetMap, Google Maps, Waze (gratuits, aucune clé API). **Aucun montant affiché.**
- Boutons « Je suis parti » et « Arrivé » : e-mail aux passagers payés, une seule fois (verrou anti double clic), journal d'audit. Seul le conducteur assigné y a accès (403 sinon).
- Tests : `Lot10ConducteurTest` ; suite : 147 verts.

**Limites** : pas de suivi GPS en direct ni de carte intégrée (liens externes) ; notifications par e-mail seulement (Web Push bloqué : bibliothèque non installable ici).

## Lot 11 — Exports et listes imprimables

**Fait**
- Bouton « Exporter (Excel) » sur Réservations et Paiements : respecte les filtres (dont « Période »), 20 000 lignes max, sans capture ni donnée inutile, cellules neutralisées contre l'injection de formule, export journalisé (qui, quand, combien de lignes).
- Départs → « Liste des passagers » : page imprimable (à enregistrer en PDF depuis le navigateur), sans montants, réservée au personnel et au conducteur du départ ; consultation journalisée.
- Le tableau de bord avait déjà places vendues, remplissage à 7 jours, ventes du mois et prochains départs.
- Tests : `Lot11ExportsTest` ; suite : 150 verts. Aucune migration.

**Limites** : pas de vrai PDF généré par le serveur (aucune bibliothèque PDF installable ici) ; le PDF se fait via « Imprimer ».

## Lot 12 — E-mails de changement d'horaire et d'arrêt

- Si l'heure d'un départ change, les passagers payés sont prévenus par e-mail. Même chose si le lieu ou l'heure de ramassage d'un arrêt change (seulement les passagers de cet arrêt). Les réservations non payées ne reçoivent rien. Tests : `Lot12ChangementsTest` ; suite : 151 verts. Aucune migration.

## Reste à faire (honnêtement non fait) — état au lot 12
> Mis à jour au lot 28 : depuis, le paiement SasPay (lots 14, 21-23), Pest (lot 15), le recadrage des photos (lot 18) et des promotions automatiques (lot 28, sans code promo) ont été faits. Le reste de la liste ci-dessous est à revoir.

Notifications Web Push (bibliothèque non installable ici), paiement SasPay (clés, accord et documentation du propriétaire nécessaires), formulaires intelligents (brouillons, copie d'un événement précédent), photos avec recadrage, scan hors ligne, CSP stricte, avis vérifiés / codes promo / parrainage / pages villes, Pest (à installer de votre côté).

## Lot 13 — Alertes (cloche) et Web Push

**Fait** : cloche avec compteur, page « Alertes » (lire, tout marquer lu), coupure par l'administrateur (Réglages → « Alertes dans le site… ») et par chaque utilisateur, alertes créées pour billets confirmés, reçu refusé, départ annulé, horaire/arrêt modifié, parti/arrivé. Abonnement du navigateur (HTTPS obligatoire, propre à chaque compte), gestionnaire Push dans `public/sw.js`. Migration additive `2026_12_02_150000`. Tests : `Lot13AlertesTest` ; suite : 155 verts.

**Limite honnête** : l'envoi Push réel (notification sur l'appareil) demande la bibliothèque `minishlink/web-push`, non installable ici (Packagist refusé) et non testé. Sans elle, le bouton d'activation n'apparaît pas et les alertes restent dans le site. Pour l'activer : voir docs/GUIDE_ADMINISTRATION.md.

## Lot 14 — Paiement en ligne SasPay, avec bascule vers Wave manuel

**Fait** (repris du code SasPay déjà utilisé par Mondialito, adapté) :
- Bouton « Payer maintenant » : page de paiement SasPay (Wave, Orange Money, MTN, Moov, carte), montant exact calculé par le serveur (entier FCFA), anti double clic.
- Billets délivrés seulement après vérification serveur : session PAID **et** transaction SUCCESS, montant demandé identique à la réservation. Sinon rien n'est délivré ; un paiement tardif (réservation expirée) ou un montant différent est journalisé « à vérifier à la main ».
- Notification SasPay `/webhooks/saspay` : signature HMAC-SHA256 sur le corps brut, horodatage ± 5 min, réponse rapide puis revérification ; vérification de secours toutes les 5 min.
- Idempotent : retour du client + notification = un seul paiement, un seul jeu de billets.
- Réglages → « Mode de paiement » : SasPay ou Wave manuel (bascule immédiate, sans toucher au code).
- Migration additive `2026_12_02_160000`. Tests : `Lot14SasPayTest` (réponses SasPay simulées, **aucun appel au vrai service**) ; suite : 163 verts.

**Retour arrière** : Réglages → Wave manuel (immédiat) ; ou vider `SASPAY_SECRET_KEY` ; puis si besoin `php artisan migrate:rollback --step=1`.
**Limite honnête** : jamais testé contre SasPay réel. Les adresses d'API viennent du code Mondialito (docs.saspay.me) ; à confirmer d'abord avec une clé de test `sk_test_…`.

## Lot 15 — Noms des départs, véhicules en 3D, suivi du car en direct, Pest

**Fait**
- **Nom des départs** : chaque départ porte le nom de sa commune de départ (champ « Nom du départ » dans l'admin, sinon le nom du premier arrêt). Affiché partout à la place de la date seule : choix du départ, récapitulatif, billets, e-mails, admin, scanner, espace conducteur, liste des passagers.
- **Véhicule en 3D** : catégorie (car standard, mini-car, VIP), couleur et description dans Véhicules. Vue 3D tournable au doigt sur la page de réservation et sur le billet ; modèle dessiné automatiquement, ou vrai modèle `.glb` envoyé par l'admin (contenu vérifié). Three.js hébergé sur le site (aucun service externe), chargé seulement quand le client appuie sur « Voir le véhicule en 3D » (économie de données).
- **Où est mon car ?** : après « Je suis parti », le conducteur peut partager sa position (au plus 12 envois/min, dernière position seulement, effacée à l'arrivée, ignorée si > 10 min). Le passager payé voit sur une carte OpenStreetMap (Leaflet hébergé sur le site) le car, son arrêt, la distance et un temps estimé ; avec « Voir ma distance », sa propre position est calculée **dans son téléphone uniquement** (jamais envoyée). Coordonnées des arrêts : champs Latitude/Longitude dans chaque départ.
- En-tête `Permissions-Policy` : géolocalisation autorisée pour le site lui-même seulement.
- **Pest** : `tests/Pest.php` ajouté ; `vendor/bin/pest` → 169 tests verts (nouveaux tests écrits en style Pest).
- **Mobile** : vérification Playwright à 360, 390, 768, 1280 et 1920 px des pages publiques et client : aucun débordement horizontal, aucune erreur JavaScript.
- Migration additive `2026_12_03_100000` (retour : `migrate:rollback --step=1`).

**Limites honnêtes** : la vue 3D par défaut est un modèle simplifié (pour la vraie apparence, envoyer un `.glb`) ; le temps estimé est approximatif (vitesse moyenne, pas d'info trafic) ; le partage de position exige que le conducteur garde la page ouverte (limite des navigateurs) ; les tuiles de carte n'ont pas pu être chargées dans mon environnement de test (réseau fermé), elles fonctionnent en ligne.

## Lot 16 — Plusieurs réservations et réservations en cours visibles

- Réservations payées : illimitées. Réservations non payées en même temps : 10 par défaut (avant : 2), réglable dans Réglages (elles bloquent des places, d'où une limite).
- L'anti-doublon ne joue plus que pendant 20 secondes (double clic, rechargement) : le client peut ensuite refaire volontairement la même réservation.
- Réservations en cours visibles partout : liste sur l'accueil (3 premières + lien), pastille avec le nombre sur l'onglet « Réservations » (mobile et ordinateur), rappel « Vous avez N autre(s) réservation(s) en cours » sur chaque réservation, bouton « Réserver d'autres places » après paiement. La page « Mes réservations » les liste déjà en « À faire maintenant ».
- Tests ajoutés dans `Lot2AuthentificationEtDoublonsTest` ; suite Pest : 172 verts. Aucune migration.

## Lot 17 — Mobile corrigé, menu allégé, « Mon trajet » façon Yango, import PDF/affiche, enregistrement toujours visible

- **Mobile (iPhone et Android)** : la page de réservation débordait à droite (bloc de 478 px dans un écran de 390 px). Cause : la grille s'élargissait d'après la rangée des départs. Corrigé (colonnes `minmax(0, 1fr)`, largeur minimale nulle) et vérifié sur le vrai site dans un navigateur à 390 px : 0 élément qui déborde.
- **Barre de menu ordinateur** : une seule ligne (Événements · Réservations · Mon trajet) ; profil, contrôle, administration, devis et déconnexion regroupés dans le menu du compte.
- **Barre mobile du client** : « Devis » remplacé par **Mon trajet** (Devis reste visible pour les visiteurs non connectés).
- **Mon trajet** : carte, temps estimé, barre d'approche du car, lieu proche (OpenStreetMap/Nominatim, mis en cache), image du car à sa couleur, plaque, nom du chauffeur, « Aller à mon arrêt » et « Rejoindre le car » (Google Maps à pied), « Ma distance » calculée dans le téléphone, aide « Comment retrouver mon car ? ». Bouton « Appeler » seulement si l'admin l'active (Réglages).
- **Véhicule** : image 3D fixe (plus de rotation, le défilement n'est plus bloqué), sans catégorie ; couleur + plaque + chauffeur.
- **Import** : Événements → « Importer depuis un PDF / une affiche » et, sur un événement, « Importer zones et arrêts ». PDF lu automatiquement (pdftotext si présent), texte collé toujours accepté, images lues par l'IA Claude si `ANTHROPIC_API_KEY` est renseignée. Une commune = un départ fermé, arrêts dans l'ordre, heures et prix par défaut ; relancer l'import ne crée pas de doublon ; le document n'est pas conservé ; import journalisé.
- **Affiches** : gardées entières (plus de recadrage forcé 16:9), fond flouté autour.
- **Formulaires admin** : bouton Enregistrer collé en bas de l'écran (pages et fenêtres), réglages compris.
- Tests : `Lot17ImportEtTrajetTest` + Lot 15 mis à jour ; suite Pest : 179 verts. Aucune migration. Aucune nouvelle bibliothèque Composer.

## Lot 18 — Lecture OCR dans le navigateur, date + heure séparées, recadrage, contrôleur à appeler

- **Lecture des affiches et PDF sans IA payante** : OCR **Tesseract.js 7.0** et **pdf.js 5** hébergés sur le site (`public/vendor/tesseract`, `public/vendor/pdfjs`, module `public/js/cotatrans-ocr.js`). Lecture faite dans le navigateur de l'admin ; aucun service extérieur. Plusieurs passages (image d'origine + versions contrastées) et liste des grandes salles d'Abidjan pour corriger les lieux. Résultat sur l'affiche Fally Ipupa : date, lieu et « IPUPA » remplis ; un titre dessiné en logo reste à taper. La lecture des reçus Wave utilise désormais la même version hébergée (plus de CDN).
- **Import** : fenêtre « Importer… » avec lecteur de fichier ; les champs Titre / Date / Heure / Lieu / Zones se remplissent, l'admin corrige puis valide. Événement créé en brouillon, départs fermés, fiche ouverte directement pour modifier. L'affiche lue devient l'image de l'événement (ré-encodée, sans données cachées). Clé IA retirée.
- **Date et heure séparées** (événement, départ, retour) : date pré-remplie depuis l'événement, sélecteur d'heure avec suggestions toutes les 30 min ; départ = 2 h avant le début ; nouvel arrêt = 10 min après le précédent.
- **Images** : recadrage (crayon) sur l'affiche et la bannière ; aperçus réduits ; affiche à côté des informations sur ordinateur.
- **Appeler** dans « Mon trajet » : numéro du **contrôleur** affecté au départ (nouveau champ « Contrôleur à bord »), sinon celui du chauffeur ; appel direct. Réglage d'affichage retiré. Migration additive `2026_12_03_120000`.
- Filament : déjà en v5 (dernière version majeure) ; mise à jour des correctifs 5.x à faire depuis votre ordinateur (Packagist inaccessible ici).
- Tests : 182 verts (Pest).

## Lot 19 — Profil et véhicule du chauffeur

- Espace chauffeur → **Mon profil et mon véhicule** (`/conducteur/profil`) : nom, téléphone, photo (ré-encodée, sans données cachées) ; véhicule : nom, marque et modèle, couleur (12 couleurs courantes + « Autre »), immatriculation (unique), places, confort. Aperçu en direct de ce que voit le passager.
- Le chauffeur ne modifie que **son** véhicule (vérifié côté serveur) ; s'il n'en a pas, il le crée et il est attribué à ses prochains trajets sans véhicule. Chaque modification est inscrite au journal d'audit (avant / après).
- « Mon trajet » affiche maintenant la photo du chauffeur et la marque du véhicule. Admin : champs « Marque et modèle » et « Chauffeur attitré » dans Véhicules.
- Migration additive `2026_12_03_130000`. Tests : `Lot19ProfilChauffeurTest` ; suite : 186 verts.

## Lot 20 — Espaces adaptés au rôle, écrans chauffeur refaits

- **Navigation par rôle** (barre du bas sur mobile, menu en haut sur ordinateur) : visiteur (Accueil, Événements, Devis, Connexion) · client (Accueil, Réservations, Mon trajet, Compte) · chauffeur (Mes trajets, Mon véhicule, Alertes, Compte) · contrôleur (Contrôle, Alertes, Compte) · administrateur (Accueil, Contrôle, Admin, Compte). Le logo ramène chacun à son espace.
- **Mes trajets (chauffeur)** : grande carte du prochain trajet (heure, commune, état, passagers / places, arrêts), liste « Ensuite », trajets terminés repliés, véhicule (couleur + plaque) en raccourci.
- **Fiche trajet (chauffeur)** : état, 3 chiffres (heure, passagers, arrêts), itinéraire en ligne avec passagers par arrêt et boutons Google Maps / Waze (coordonnées si connues), un seul gros bouton en bas : « Je pars maintenant » (prévient les passagers ET lance le partage GPS) puis « Je suis arrivé » (arrête le partage). Le partage reprend tout seul si la page est rouverte pendant le trajet.
- Erreur 500 chez le chauffeur : non reproduite en local ; cause probable côté serveur = migrations non lancées (`php artisan migrate --force`).
- Tests : 187 verts.

## Lot 21 — SasPay vérifié, frais déduits, aide aux prix (5 décembre 2026)

- **Vérification de l'existant** : SasPay (lot 14) est déjà intégré et conforme à la documentation SasPay actuelle (page de paiement hébergée, adresse bac à sable, statut toujours redemandé à SasPay, notification signée HMAC sur 5 minutes). Wave manuel reste en place et se rebascule dans Réglages → Mode de paiement. Rien n'a été remplacé.
- **Frais déduits** (décision du propriétaire) : la page de paiement SasPay est créée avec `fee_charge_mode = DEDUCTED` (réglable : `SASPAY_MODE_FRAIS`). Le client paie le prix affiché, la marge est déjà dans le prix.
- **`.env.example`** : lignes SasPay ajoutées (clé, secret des notifications, pays, mode de frais). Ce qui manquait pour configurer le serveur.
- **Aide aux prix** sous les champs de prix (arrêts des départs, zones, types de billets) : net estimé, alerte petit montant, prix ronds avec bouton « Utiliser ». Calcul dans `App\Support\FraisPaiement`, taux dans `config/cotatrans.php → frais` (3,9 % min. 8 F ; 3,2 % + 50 F par retrait). Estimations seulement.
- Vérifié dans un navigateur (ordinateur clair, téléphone sombre) : panneau lisible, bouton qui remplace le prix, y compris dans une ligne d'arrêt.
- Tests : 174 tests au format classe verts (8 nouveaux). Les 3 fichiers Pest (lots 15, 17, 19) n'ont pas pu tourner ici (Pest absent de mon environnement), non modifiés.

**Limites honnêtes**
- `fee_charge_mode` n'est appliqué par SasPay que si l'option « ALLOW_CLIENT_OVERRIDE » est active sur votre compte ; sinon c'est le réglage de votre tableau de bord SasPay qui compte.
- Les taux de frais affichés viennent de votre fiche « Comprendre les frais » ; vérifiez-les avec votre contrat SasPay.

**À faire de votre côté**
1. Dans le `.env` du serveur : `SASPAY_SECRET_KEY`, `SASPAY_WEBHOOK_SECRET`, puis `php artisan config:clear`.
2. Tableau de bord SasPay : adresse de notification `https://cotatrans.com/webhooks/saspay` ; mode de frais « déduits ».
3. Un essai avec une clé `sk_test_…` (numéro de test finissant par 0 = succès), puis la clé `sk_live_…`.

## Lot 22 — Adresse des notifications SasPay enregistrable (5 décembre 2026)

- Problème : SasPay refusait d'enregistrer `https://cotatrans.com/webhooks/saspay` (« l'endpoint ne répond pas correctement »). L'adresse répondait 401 à toute notification non signée par un secret connu du serveur, et 405 à une simple ouverture : un essai de SasPay au moment de l'enregistrement échouait donc tant que le secret n'était pas déjà dans le `.env`.
- Correction : une notification non signée (ou mal signée, ou trop vieille) reçoit maintenant 200 `{"traite": false}` et n'entraîne **aucune action** (seulement une ligne dans le journal). Seule une signature valide déclenche quelque chose, et ce quelque chose consiste toujours à redemander le statut à SasPay : rien n'est jamais cru sur parole.
- Ouverte dans un navigateur, l'adresse affiche un état simple : clé SasPay présente/absente, secret des notifications présent/absent (jamais leur valeur).
- Tests : SasPay 9/9 (2 réécrits/ajoutés).

## Lot 23 — Audit du paiement SasPay (5 décembre 2026)

Contexte : premiers paiements réels refusés (« Refusé par l'opérateur »). Cause côté opérateur : solde insuffisant (Wave et Moov refusent avant d'ouvrir l'application). Rien à corriger dans CotaTrans pour ce refus. L'audit a en revanche trouvé 4 vrais défauts, corrigés :

1. **Grave — second essai jamais vu.** Après un essai refusé (solde insuffisant), CotaTrans oubliait la page SasPay. Or SasPay laisse le client réessayer sur la même page : s'il rechargeait son compte et payait, l'argent arrivait mais **aucun billet n'était délivré** et rien ne le signalait. Désormais la page n'est oubliée que si elle est expirée ou annulée, et « Reprendre le paiement » rouvre la même page.
2. **Paiement après expiration non signalé.** La page SasPay restait payable après la libération des places, et un tel paiement n'était jamais détecté. Désormais la page SasPay se ferme avec la réservation (`expires_at`, au moins 15 minutes, réservation prolongée d'autant), le filet de sécurité surveille aussi les réservations expirées/annulées, et un paiement tardif passe en **Remboursement à faire** (une seule alerte dans le Journal d'audit, plus de répétition toutes les 5 minutes).
3. **Dernière seconde.** Avant d'expirer une réservation, le statut est redemandé à SasPay : un client qui vient de payer n'est pas expiré.
4. **La page « se met à jour toute seule » ne le faisait pas** pendant le paiement : elle vérifie maintenant toutes les 10 secondes (au plus une fois toutes les 10 s par réservation). Bouton « Reprendre le paiement », rappel Orange Money (#144*82#), message clair au retour si le paiement doit être remboursé.

Aussi : devise contrôlée (XOF uniquement).
Vérifié conforme à la documentation : adresses live/bac à sable, champs `status`/`transaction_id`/`transaction_status` de la session, `status`/`requested_amount` de la transaction, signature des notifications.
Tests : 183 verts (8 nouveaux dans `Lot23AuditSasPayTest`, dont 5 qui échouaient sur l'ancien code).

## Lot 24 — Bibliothèque d'itinéraires et import intelligent des départs (5 décembre 2026)

Demande : réutiliser un départ (ex. Bobo devant le zoo → Carrefour Azur → Mairie → Agripac) sur d'autres événements avec des prix qui peuvent changer, le modifié étant ré-enregistré ; ajouter les arrêts comme les zones (créés à la volée avec leur prix) ; un import d'images / PDF bien meilleur, en JavaScript, sans clé Anthropic ; un espace départs plus ergonomique.

- **Bibliothèque d'itinéraires** (tables `itineraires`, `itineraire_arrets`, colonne `departs.itineraire_id`) : chaque départ enregistré (création, modification, import, bibliothèque) y ajoute son trajet. Empreinte = commune + arrêts dans l'ordre + prix + points de rendez-vous : identique → rattaché (pas de doublon) ; différent → **nouvelle variante**, l'ancienne intacte. Les écarts d'horaire sont gardés (« +10 min ») sans créer de variante.
- **Onglet Départs** d'un événement : « Depuis la bibliothèque » (plusieurs itinéraires cochés → un départ chacun, heures recalculées, retour après minuit géré, itinéraires déjà présents grisés), « Importer (image, PDF, texte) », « Créer à la main ». État vide explicatif.
- **Formulaire de départ** : « Partir d'un itinéraire enregistré » (création) remplit nom, arrêts, prix, rendez-vous, heures ; arrêts en **tableau** (une ligne par arrêt) ; nouvel arrêt créé avec son prix depuis la ligne ; « Position GPS » unique (coller latitude, longitude ou un lien Google Maps) ; aide aux frais réduite à « net ≈ … ».
- **Page Itinéraires** (Catalogue) : liste, parcours, fourchette de prix, utilisations ; renommer, masquer, supprimer ; import direct ; ajout groupé à un événement.
- **Import intelligent** : `public/js/cotatrans-departs.js` (analyse, testée par `node --test tests/js/cotatrans-departs.test.cjs`) et `public/js/cotatrans-import-departs.js` (aperçu modifiable). Même principe que les reçus Wave : l'OCR (Tesseract.js) et pdf.js lisent dans le navigateur, le lecteur extrait des champs précis, l'administrateur corrige, `App\Support\StructureImport` revérifie tout côté serveur. Reconnaît : tableaux de PDF (format CotaTrans, plusieurs événements), messages WhatsApp (emojis, gras), flèches, virgules, prix et heures par arrêt, prix commun, points de rendez-vous, surnoms (Bobo, Yop…), arrêts connus mal écrits, itinéraires déjà enregistrés (« Reprendre ses prix »). Les lectures en double de l'OCR sont fusionnées. Arrêt sans prix → refus clair tant qu'aucun prix n'est donné.
- Vérifié dans un navigateur : onglet, aperçu (ordinateur et téléphone), formulaire en tableau, bibliothèque, lecture d'une affiche image (2 départs, 6 arrêts, prix, heures et rendez-vous justes).
- Tests : 196 PHP verts (13 nouveaux dans `Lot24ItinerairesTest`), 7 tests du lecteur JS. Les tests Pest des lots 15, 17 et 19 ont été rejoués (convertis temporairement) : verts.

**Migration** : `2026_12_05_100000_create_itineraires` (ajouts seulement). Retour : `php artisan migrate:rollback --step=1`. Pour mettre les départs déjà créés dans la bibliothèque : `php artisan itineraires:remplir` (une fois ; sans doublon si relancée).

## Lot 25 — Suppression des zones, une par une ou en masse (5 décembre 2026)

- Page Zones : bouton **Supprimer** par ligne (la confirmation dit où la zone sert), **sélection multiple** → Supprimer / Désactiver / Activer.
- Filtres pour retrouver le désordre d'un import : « Noms suspects » (longs, avec des prix, des guillemets, des parenthèses…), « Jamais utilisées », « Créées ces 7 derniers jours ». Colonnes « Utilisée dans » (départs), « Vendue », « Créée ».
- Sécurité (`App\Actions\Zones\SupprimerZones`) : une zone **déjà vendue n'est jamais supprimée** (bouton grisé, listée à part en masse : la désactiver). Sinon elle est retirée des départs (ordre et point principal recalculés) et des itinéraires : itinéraire vide supprimé, itinéraire devenu identique à un autre fusionné (ses départs rattachés), nom mis à jour. Chaque suppression est notée dans le Journal d'audit.
- Tests : 200 verts (4 nouveaux dans `Lot25SuppressionZonesTest`). Vérifié dans un navigateur.

## Lot 26 — Suppression des départs corrigée (5 décembre 2026)

- Problème : « Erreur lors du chargement de la page » en supprimant un départ. Le bouton n'apparaissait que si aucune place n'était réservée, mais des **réservations expirées ou annulées** (paniers abandonnés, ex. essais de paiement) pointaient encore vers le départ : la base refusait la suppression.
- Correction (`App\Actions\Departs\SupprimerDepart`) : les paniers abandonnés (expirés/annulés, **sans aucun paiement ni billet**) sont effacés avec le départ. Un départ avec une réservation payée ou en cours, un paiement (même refusé) ou un billet n'est **jamais** supprimé : message clair, mettre le statut « Annulé ». Les arrêts partent avec le départ, l'itinéraire reste dans la bibliothèque. Noté au Journal d'audit.
- Bouton « Supprimer » (confirmation qui dit pourquoi c'est impossible le cas échéant) et **« Supprimer la sélection »** dans l'onglet Départs d'un événement et sur la page Départs.
- Tests : 204 verts (4 nouveaux dans `Lot26SuppressionDepartsTest`).

## Lot 27 — Carrousel de l'accueil, événements « À la une », bouton d'installation (5 décembre 2026)

- **Carrousel d'accueil** (Catalogue → Carrousel d'accueil, table `diapositives`) : diapositives **événement** (affiche montrée entière sur un fond flouté, date, lieu, prix « Aller-retour dès », bouton « Réserver mon transport » ; chaque texte remplaçable) ou **libres** (image, titre, texte, bouton, lien du site ou https seulement). Ordre par glisser, activation, période d'affichage. Une diapositive d'événement disparaît seule si l'événement est passé ou n'est plus publié. Boutons « Ajouter des événements » (plusieurs d'un coup) et, dans la liste des événements, « Ajouter au carrousel » / « Retirer du carrousel » (un ou en masse). Sans diapositive : la bannière de présentation reste seule.
- Sur le site : glisser au doigt (défilement natif), points avec barre de progression, flèches, bouton pause, clavier. Défilement automatique en pause au survol, au toucher, onglet caché, et désactivé si l'appareil demande moins d'animations. Réglages → Site : garder la présentation CotaTrans en 1re diapositive (oui par défaut ; sinon un titre principal caché reste pour Google), secondes par diapositive.
- **À la une** (`evenements.a_la_une`, `position_une`) : en haut de la liste du site avec un badge, dans l'ordre des positions (1 = premier). Les autres : **date de création** (le plus récent en haut, comme demandé) ou date de l'événement (Réglages → Site). Admin : étoile et position modifiables directement dans la liste, filtre, actions groupées « Mettre à la une » / « Retirer de la une », liste triée de la même façon.
- **Bouton d'installation** déplacé sous la présentation du pied de page : vrai bouton (icône, « Installer l'application », « Gratuit · alertes de départ »), pleine largeur sur téléphone. Toujours affiché seulement quand l'appareil peut installer l'application.
- Vérifié dans un navigateur (ordinateur et téléphone, défilement automatique, administration). Tests : 210 verts (6 nouveaux dans `Lot27CarrouselUneTest`).

**Migration** : `2026_12_05_120000_carrousel_et_une` (ajouts seulement).

## Lot 28 — Promotions, événements privés par lien, transport privé VIP (9 décembre 2026)

Détail complet, règles et déploiement : `docs/MODULES_PROMOTIONS_PRIVES_VIP.md`.

- **Promotions** (Ventes → Promotions) : remise en FCFA ou en %, par itinéraire, commune ou arrêts, période, brouillon/programmée/active/expirée/désactivée, priorité sans cumul, aperçu avant/après, prix plancher 100 F. Prix normal barré côté client ; prix payé, prix normal et promotion figés sur chaque réservation. Les prix de base ne sont jamais modifiés.
- **Événements privés** : visibilité public/privé, lien secret (`/evenements/acces/{jeton}`), régénération, désactivation, expiration, code d'accès chiffré. Absents de la liste, de la recherche, du carrousel, du sitemap ; `noindex`. Contrôle serveur : un départ ne se réserve que depuis la page de son événement.
- **Transport VIP** (menu Transport VIP) : catégories avec image et tarifs (base, commune, événement, aller-retour, heure, ou devis), demande client avec prix estimé en direct, statuts de « Demande reçue » à « Terminée », devis, paiement total ou acompte + solde par le circuit existant (SasPay ou Wave), affectation véhicule/chauffeur avec contrôle des chevauchements (courses privées et départs en car), planning hebdomadaire, réglages. Aucun billet ni place de car pour un paiement VIP.
- **Design (inspiré du modèle fourni, aux couleurs CotaTrans)** : barre du bas sombre et flottante avec bouton central orange « Réserver » (visiteurs et clients) ; « Mon trajet » avec panneau sombre, référence, carte chauffeur (Appeler, Message) ; « Mes réservations » avec barre d'avancement Réservé → Payé → En route → Arrivé, bouton « Suivre » et section Transport privé.

**Migrations** (ajouts seulement) : `2026_12_09_100000_create_promotions`, `2026_12_09_110000_add_visibilite_aux_evenements`, `2026_12_09_120000_create_transport_vip`.

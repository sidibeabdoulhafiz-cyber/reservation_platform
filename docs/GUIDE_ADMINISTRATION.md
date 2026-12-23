# Guide d'administration Cotatrans

Écrit pour une personne qui n'est pas développeuse. Ce guide grandit à chaque lot.

## Se connecter à l'administration
Adresse : `https://cotatrans.com/admin`. Utilisez votre e-mail et votre mot de passe. Si la double authentification est activée, saisissez aussi le code à 6 chiffres de votre application.

## Activer la double authentification (recommandé)
1. Installez une application d'authentification sur votre téléphone (Google Authenticator, Microsoft Authenticator ou Authy).
2. Dans l'administration, ouvrez « Mon profil » (menu en haut à droite).
3. Activez l'authentification par application, scannez le QR code, saisissez le code affiché.
4. **Notez les codes de secours** dans un endroit sûr (papier, gestionnaire de mots de passe). Ils servent si vous perdez votre téléphone.
5. Quand tous les administrateurs l'ont fait, demandez à ce que `ADMIN_2FA_OBLIGATOIRE=true` soit ajouté au fichier `.env` du serveur.

## Journal d'audit
Menu « Plateforme » > « Journal d'audit ». Il montre qui a validé ou refusé un paiement, annulé une réservation, changé le rôle d'un compte ou son mot de passe. On ne peut ni le modifier ni le supprimer. En cas de doute sur un paiement ou un compte, c'est la première page à regarder.

## Règles de protection des comptes
- Vous ne pouvez pas changer votre propre rôle ni vous désactiver.
- Le dernier administrateur actif ne peut jamais être retiré ni désactivé.
- Pour changer le rôle d'un administrateur, un autre administrateur doit le faire.

## Règle de remboursement
Le voyage est maintenu si au moins 50 % des places sont vendues. Sinon il est annulé et tout le monde est remboursé. En dehors de ce cas, il n'y a pas de remboursement. (La mise en place automatique de cette règle viendra dans un prochain lot.)

## Mise à jour du serveur
Voir `DEPLOIEMENT.md`. Après une mise à jour qui ajoute des tables, lancez `php artisan migrate`.

## Dates, filtres et fiche utilisateur
- Chaque liste (utilisateurs, paiements, réservations, messages, événements, véhicules) montre « Créé le » et « Modifié le ». Le filtre **Période** garde les lignes entre deux dates.
- Utilisateurs → **Fiche** : toutes les informations d'un compte (dates, double authentification, réservations, total payé).
- Utilisateurs → **Anonymiser** : efface les données personnelles d'un compte après confirmation et motif. Impossible sur votre propre compte ou sur le dernier administrateur. L'action est inscrite au journal d'audit.

## Règle des 50 % et remboursements
- 24 h avant chaque départ, le site vérifie les places payées. 50 % ou plus : le voyage est maintenu. Moins : il est annulé, les clients reçoivent un e-mail.
- Réservations → filtre **Remboursement à faire** : remboursez chaque client vous-même (Wave), puis cliquez **Marquer remboursé**. La liste avec noms et numéros est sur le tableau de bord (section Remboursements), à imprimer ou en Excel. Le site ne rembourse jamais automatiquement.
- Le serveur doit faire tourner la tâche planifiée (`php artisan schedule:run` chaque minute).

## Conducteurs
- Utilisateurs → modifier un compte → Rôle **Conducteur**.
- Départs → champ **Conducteur**. Il voit ses trajets sur le site (menu « Mes trajets »), sans aucun prix.
- « Je suis parti » / « Arrivé » préviennent les passagers payés par e-mail.

## Exports et listes
- Réservations et Paiements → **Exporter (Excel)** : exporte ce que vous voyez (filtres et période compris). Chaque export est inscrit au journal d'audit.
- **Heure de retour** : page d'un événement → bouton « Heure de retour » (tous les cars), ou dans un départ → champ « Retour » (un seul car).
- **Agent de bord** : choisissez-le dans le départ → « Contrôleur à bord ». Il voit alors ses clients (noms, arrêts, appel) dans son menu « Passagers », dès maintenant.
- Événements → **Participants** : tous les participants par commune (noms, numéros, arrêts), une page imprimée par commune, ou Excel.
- Départs → **Liste des passagers** → bouton « Imprimer / enregistrer en PDF ». Aucun prix n'y figure.

## Changements d'horaire
Quand vous modifiez l'heure d'un départ ou le point/heure de ramassage d'un arrêt, les passagers payés concernés reçoivent un e-mail automatiquement. Vérifiez l'heure avant d'enregistrer.

## Alertes et notifications sur téléphone
- La cloche en haut du site affiche les alertes non lues. Réglages → « Alertes… » les coupe pour tout le monde ; chaque client peut les couper sur sa page Alertes.
- **Activer les notifications sur l'appareil (Web Push)** — à faire une fois sur le serveur :
  1. `php artisan notifications:activer` : crée les deux clés dans le `.env` (une seule fois ; ne les partagez jamais, ne les mettez jamais sur GitHub).
  2. `php artisan optimize:clear` puis `php artisan optimize`.
- Suivi du car : le conducteur touche « Je pars maintenant » et **garde la page ouverte**. Chaque passager voit une notification qui reste affichée (« Votre car arrive dans 4 min ») et se met à jour seule. L'arrêt doit avoir une position GPS dans le départ.
- Les navigateurs demandent la permission au client. Sur iPhone, l'application doit d'abord être installée sur l'écran d'accueil.

## Paiement en ligne SasPay
1. Dans le tableau de bord SasPay, récupérez la clé secrète et le secret des notifications. Déclarez l'adresse de notification : `https://cotatrans.com/webhooks/saspay`.
2. Dans le `.env` du serveur (jamais ailleurs) : `SASPAY_SECRET_KEY=sk_test_...` (commencez par la clé de test), `SASPAY_WEBHOOK_SECRET=...`, puis `php artisan config:clear`.
   Pour vérifier le serveur : ouvrez `https://cotatrans.com/webhooks/saspay` dans un navigateur. Vous devez voir « cle_saspay : présente » et « secret_notifications : présent ».
3. Faites un essai complet avec la clé de test, puis remplacez-la par la clé `sk_live_...`.
4. **En cas de problème avec SasPay** : Réglages → Mode de paiement → **Wave manuel**. Les clients reviennent au lien Wave + reçu, immédiatement.
5. Frais : `SASPAY_MODE_FRAIS=DEDUCTED` (par défaut) = le client paie exactement le prix affiché, les frais sont retirés de votre part. SasPay n'en tient compte que si l'option « ALLOW_CLIENT_OVERRIDE » est active sur votre compte : sinon, choisissez « frais déduits » directement dans le tableau de bord SasPay.
6. Un paiement reçu mais non délivré (payé trop tard, montant différent) apparaît dans le Journal d'audit (« paiement.en_ligne_a_verifier ») : vérifiez-le dans SasPay et remboursez si besoin.

## Aide aux prix (frais Mobile Money)
Sous chaque champ de prix (arrêts d'un départ, prix par défaut des zones, types de billets), un encadré se met à jour pendant la saisie :
- ce qu'il vous reste sur un billet après les frais d'encaissement (3,9 %, min. 8 F) et de retrait vers Wave (3,2 %) ; les 50 F fixes du retrait sont payés une seule fois par retrait groupé ;
- une alerte sous 1 500 F : retirez plutôt en une fois, après plusieurs paiements ;
- des prix ronds pour toucher le montant saisi en net, avec un bouton « Utiliser … F » qui remplace le prix.
Ce sont des estimations : aucun paiement n'en dépend. Si vos taux changent, ajustez `FRAIS_ENCAISSEMENT_TAUX`, `FRAIS_ENCAISSEMENT_MIN`, `FRAIS_RETRAIT_TAUX`, `FRAIS_RETRAIT_FIXE` dans le `.env`.

## Départs : bibliothèque d'itinéraires et import intelligent
Dans un événement, onglet **Départs et itinéraires**, trois boutons :
- **Depuis la bibliothèque** : cochez les trajets déjà enregistrés, donnez l'heure au 1er arrêt. Un départ est créé pour chacun avec ses arrêts, ses prix, ses points de rendez-vous et ses écarts d'horaire. Rien à ressaisir.
- **Importer (image, PDF, texte)** : choisissez une ou plusieurs images (affiche, capture WhatsApp), un PDF, ou collez un texte. Le navigateur lit les départs, arrêts, prix, heures et points de rendez-vous (aucune clé, rien n'est envoyé ailleurs). Un **aperçu modifiable** s'affiche : corrigez un nom, un prix, l'ordre, ajoutez ou retirez un arrêt, puis « Créer les départs ». Les arrêts déjà connus sont reconnus même mal écrits (« Treichvile »), les nouveaux sont créés avec leur prix. Les départs importés sont **fermés** : vérifiez véhicule et places, puis ouvrez-les.
- **Créer à la main** : en haut, « Partir d'un itinéraire enregistré » remplit tout ; les arrêts sont en tableau (une ligne par arrêt). Position GPS : collez « latitude, longitude » copiées dans Google Maps.

La **bibliothèque** (menu Catalogue → Itinéraires) se remplit toute seule : chaque départ enregistré y ajoute son trajet. Même trajet et mêmes prix = même itinéraire (pas de doublon). Prix ou arrêts changés = **nouvelle variante**, l'ancienne reste disponible. Vous pouvez y renommer, masquer, supprimer un itinéraire, en importer directement depuis un document, ou en ajouter plusieurs d'un coup à un événement.

Écriture comprise dans un texte : une commune seule sur une ligne (« ABOBO », « Yopougon : … ») ouvre un départ ; les arrêts sont séparés par des retours à la ligne, des virgules ou des flèches (→) ; « 2000 F », « 1.500 FCFA », « 15h30 » sont repris par arrêt ; « devant… », « en face de… », « à côté de… » deviennent le point de rendez-vous ; « Prix : 2000 F » s'applique aux arrêts sans prix ; « Destination… » est ignoré.

## Nom des départs
Départs → **Nom du départ (commune de départ)** : la commune où le véhicule fait son premier ramassage (ex. Yopougon). C'est ce nom que voient les clients. Laissé vide, le site prend le nom du premier arrêt.

## Véhicules en 3D
Véhicules → **Catégorie** (car standard, mini-car, VIP), **Couleur**, **Description**. Les clients voient le véhicule en 3D. Pour la vraie apparence, envoyez un fichier **.glb** (modèle 3D réel, 15 Mo max). Sur le serveur, `php artisan storage:link` doit avoir été lancé une fois.

## Suivi du car en direct
1. Pour chaque arrêt d'un départ, renseignez **Latitude / Longitude** (Google Maps : clic droit sur le point → cliquez sur les coordonnées pour les copier).
2. Le conducteur appuie sur « Je suis parti » puis **Partager ma position**, et garde la page ouverte.
3. Les passagers voient le car, leur arrêt et leur distance. Leur propre position ne quitte jamais leur téléphone. Le partage s'arrête à « Arrivé ».

## Tests (Pest)
Sur votre ordinateur : `vendor/bin/pest`. Pest ne sert qu'à tester : il n'est **pas** installé sur le serveur en ligne (`composer install --no-dev`), et c'est normal.

## Nombre de réservations par client
Un client peut faire autant de réservations payées qu'il veut. Réglages → **Réservations non payées en même temps** limite celles qui attendent un paiement (10 par défaut), pour éviter qu'une personne bloque des places sans payer.

## Importer événements, départs et arrêts depuis un PDF ou une affiche
1. Événements → **Importer depuis un PDF / une affiche** (ou, dans un événement : **Importer zones et arrêts**).
2. Cliquez sur **Choisir un PDF ou une affiche**. La lecture se fait dans votre navigateur (10 à 40 secondes pour une image).
3. Vérifiez les champs remplis (titre, date, heure, lieu, zones). Un titre dessiné comme un logo doit souvent être tapé.
4. Indiquez le prix par arrêt, les places, l'heure de départ (minutes avant le début) et l'écart entre deux arrêts, puis **Lire et préparer**.
5. La fiche de l'événement s'ouvre : tout est en brouillon (événement) et fermé (départs). Modifiez ce qu'il faut, puis publiez l'événement et ouvrez les départs.
6. Relancer l'import ne crée pas de doublon.

## Dates et heures
Chaque date se saisit en deux champs : **date** (calendrier) et **heure**. Dans un départ, la date de l'événement est déjà remplie, l'heure proposée est 2 h avant le début, et chaque nouvel arrêt est proposé 10 min après le précédent.

## Contrôleur à bord
Départs → **Contrôleur à bord** : son numéro s'affiche aux passagers de ce départ (bouton « Appeler le contrôleur » dans « Mon trajet »). Sans contrôleur, c'est le numéro du chauffeur. Renseignez le téléphone dans la fiche Utilisateur.

## Mon trajet (côté client)
Les clients suivent leur car dans l'onglet **Mon trajet** : carte, temps estimé, car à sa couleur avec plaque et chauffeur, boutons Google Maps. Pour que la carte marche : coordonnées des arrêts renseignées et chauffeur qui partage sa position. Le bouton « Appeler » compose le numéro du contrôleur du départ (ou du chauffeur).

## Profil et véhicule du chauffeur
Le chauffeur remplit lui-même, depuis son espace (« Mon profil et mon véhicule ») : son nom, son téléphone, sa photo, et son véhicule (nom, marque, couleur, immatriculation, places, confort). Les passagers voient ces informations dans « Mon trajet ». Vous pouvez aussi désigner le « Chauffeur attitré » d'un véhicule dans Véhicules. Toute modification est visible dans le Journal d'audit.

## Carrousel de l'accueil et événements « À la une »
- **Catalogue → Carrousel d'accueil** : « Ajouter des événements » (cochez-en plusieurs) ou « Nouvelle diapositive » (événement ou diapositive libre : image, titre, texte, bouton). Glissez les lignes pour l'ordre. Une période (du… au…) permet de programmer une promo. Les diapositives d'événements passés disparaissent seules.
- Depuis la liste des événements : menu ⋮ → « Ajouter au carrousel », ou cochez plusieurs événements → « Ajouter au carrousel ».
- **À la une** : cliquez l'étoile dans la liste des événements (ou fiche → Mise en avant) et donnez une position (1 = tout en haut). Les autres événements suivent, les plus récemment créés en premier (modifiable : Réglages → Site → « Ordre des événements »).
- Réglages → Site : présentation CotaTrans en 1re diapositive (recommandé), secondes par diapositive.

## Billets pour des proches
- À la réservation, le client choisit **Pour moi** (un seul billet, à son nom) ou **Pour quelqu'un d'autre** (un ou plusieurs billets, seulement pour ces personnes). Le nom de chaque proche est obligatoire, son WhatsApp est facultatif.
- S'il a déjà un billet à son nom pour ce trajet, le site le lui rappelle et demande le nom de l'autre personne. Deux vrais homonymes : ajouter un deuxième prénom.
- L'e-mail contient **un PDF par passager**, à son nom. Depuis la réservation, le client envoie chaque billet (WhatsApp ou PDF) et peut **masquer** cette partie.
- Chaque QR code est unique : il ne dépend ni du nom ni du numéro de téléphone.

## Remerciements (menu Plateforme → Remerciements)
1. **Nouveau remerciement** → choisissez l'événement (ou, depuis la fiche d'un événement : **Remercier les clients**).
2. Clients : tous ceux qui ont payé, seulement ceux dont le billet a été scanné, ou **choisis dans la liste**.
3. Relisez le message, puis **M'envoyer un essai**.
4. Quand : **maintenant**, **à une date choisie** (seul choix si l'événement n'est pas fini ; la liste des clients est faite au moment de l'envoi), ou **un par un** avec le bouton « Envoyer » en face de chaque client.
5. **Mettre en pause**, **Arrêter** : sur chaque remerciement. **Tout mettre en pause** : en haut de la liste.
Chaque client ne reçoit qu'un remerciement par événement. Ceux qui cliquent « Ne plus recevoir ces e-mails » sont écartés ; ils reçoivent toujours leurs billets. L'envoi automatique a besoin de la tâche planifiée.

## E-mails partis et restants
- Visibles sur le tableau de bord, dans **Remerciements** et dans **Suivi des e-mails**.
- Réglages → E-mails : **E-mails autorisés par jour** (300 pour l'offre gratuite Brevo) et **E-mails gardés pour les billets** (100). Quand il ne reste que cette réserve, les remerciements s'arrêtent seuls et reprennent le lendemain.
- Avec la clé API Brevo (BREVO_API_KEY), les chiffres sont vérifiés auprès de Brevo ; sinon le site compte lui-même.

## Suivi des e-mails (menu Plateforme)
Chaque e-mail : la date, à qui (nom et adresse), lequel (code de vérification, billets…), par quel service, et le résultat.
- **Reçu**, **Reçu et ouvert** : confirmé par Brevo (vérifié toutes les 10 minutes).
- **Non reçu** : parti, mais l'adresse n'existe pas ou a refusé. Brevo le décompte quand même.
- **Jamais parti** : refusé dès l'envoi, avec la cause. Non décompté.
- **Parti, réception non confirmée** : e-mail envoyé par la boîte LWS, qui ne donne pas cette information, ou e-mail ancien.
Seuls les e-mails passés par Brevo sont retirés du quota Brevo. Le suivi a besoin de BREVO_API_KEY et de la tâche planifiée.

## Avis des clients (menu Plateforme)
- L'e-mail de remerciement contient des étoiles et un bouton **Donner mon avis**. Le client note, écrit, ajoute une photo s'il veut et envoie. Une fenêtre lui demande ensuite s'il veut afficher son avis sur le site : **Oui** ou **Non**.
- **Rendre public** : l'avis défile en bas de la page d'accueil (24 au maximum, les derniers choisis). **Garder privé** : il reste visible seulement ici.
- Sans un **Oui** du client, l'avis reste privé et ne peut pas être publié. Un avis modifié par le client redevient « Nouveau ».
- Avec 1 ou 2 avis publics, ils restent fixes ; à partir de 3, ils défilent.

## Notifications activées par défaut
- Toutes les alertes sont actives dès la création du compte : billets, paiement, rappels, arrivée du car, annulation, demande d'avis.
- Le téléphone demande quand même l'accord du client, une seule fois : c'est une règle d'Android et d'Apple, aucun site ne peut la passer. Sa question s'affiche directement quand un client connecté ouvre le site. S'il touche « Bloquer », il doit les réactiver lui-même dans les réglages de son navigateur.
- iPhone : le client doit d'abord ajouter CotaTrans à son écran d'accueil (une petite fenêtre lui montre comment).
- La demande d'avis part toute seule, par notification, le lendemain de chaque événement à 10 h. Pour l'arrêter ou ajouter l'e-mail : **Remerciements → Automatique**.

## Événement sur plusieurs jours : la date choisie
- La date choisie par le client est écrite sur son billet, son PDF, ses e-mails et sa page de réservation. Un pass affiche tous ses jours.
- **Réservations** : colonne « Date choisie » et filtre « Date choisie » (toutes les personnes d'un jour précis). La date est aussi dans l'export Excel et dans **Paiements à vérifier**.
- Les réservations déjà faites affichent aussi leur bonne date.

## Compte des avis
- **M'envoyer un essai** : votre avis suit le même chemin que celui d'un client. Il arrive dans **Avis des clients** avec la mention « Essai ». Cliquez sur « Rendre public » : il s'affiche en bas de l'accueil, pour les administrateurs connectés seulement. Il n'entre ni dans le total ni dans la moyenne, et vous pouvez le supprimer.
- **Avis des clients** : en haut, le nombre d'avis, la note moyenne, les nouveaux à lire et ceux qui sont publics. Un client compte pour un seul avis par événement : s'il le modifie, le total ne change pas.
- Le tableau de bord montre les nouveaux avis, et **Remerciements** le nombre d'avis reçus par événement.

## Remerciements et demandes d'avis par notification
Dans **Remerciements**, « Comment l'envoyer » propose :
- **Notification et e-mail** : le client reçoit les deux.
- **Notification, sinon e-mail** : l'e-mail part seulement chez ceux qui n'ont pas activé les notifications. Économise le quota Brevo.
- **Notification seulement** : aucun e-mail utilisé.
La programmation, la pause et l'envoi client par client marchent de la même façon pour les deux. Les notifications n'ont pas de limite par jour.

**Automatiser** (en haut de la liste) : à la fin de chaque événement, un remerciement se programme tout seul (par exemple le lendemain à 10 h). Il apparaît dans la liste et peut être corrigé ou annulé. Les événements finis avant l'activation ne sont pas concernés.

## Notification de suivi du car
Quand le chauffeur a touché « Je suis parti », chaque passager qui attend voit UNE notification qui se met à jour : minutes restantes, distance, image du car qui avance, puis « Votre car est là ! ».
- Le GPS est celui du téléphone du chauffeur : sa page « Mon trajet » doit rester ouverte.
- Les minutes sont une estimation (distance et vitesse moyenne en ville), sans les embouteillages.
- Sur iPhone, le site doit être ajouté à l'écran d'accueil ; seules les étapes importantes arrivent, sans image.
- Sur le serveur, une seule fois : php artisan notifications:activer

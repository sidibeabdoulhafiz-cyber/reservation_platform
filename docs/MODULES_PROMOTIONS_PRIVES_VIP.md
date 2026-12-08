# Promotions, événements privés, transport VIP

Documentation des trois modules ajoutés au lot 28 (décembre 2026) : fonctionnement, configuration, choix techniques.

## 1. Audit ciblé : ce qui existe et ce qu'on réutilise

| Élément existant | Rôle | Réutilisé pour |
|---|---|---|
| `zones` | Un **arrêt** (nom, prix par défaut) | Cible « arrêts » des promotions |
| `depart_zone` (`DepartZone`) | Le **tarif** d'un arrêt sur un départ (prix de base, heure, point de RDV) | Prix de base des promotions, jamais modifié |
| `departs` (`commune_depart`, `itineraire_id`) | Un car pour un événement, sa commune de départ, son itinéraire | Cibles « commune » et « itinéraire » |
| `itineraires`, `itineraire_arrets` | Bibliothèque de trajets réutilisables | Cible « itinéraire » des promotions |
| `reservations` (`prix_unitaire`, `montant`) | Le prix est **figé à la création** | Garde le prix promotionnel payé ; sert aussi de « ligne de paiement » VIP |
| `paiements`, `SasPay`, `ValidatePayment`, Wave manuel | Paiement en ligne ou reçu Wave contrôlé | Paiement VIP (total, acompte, solde) sans nouveau circuit |
| `evenements` (`statut`, `slug`) | Page publique `/evenements/{slug}` | Événements privés (même page, autre adresse) |
| `vehicules` (catégorie `vip` déjà prévue), `users` rôle conducteur | Flotte et chauffeurs | Affectation VIP |
| Journal d'audit, Notifier (Brevo), alertes | Traçabilité et e-mails | Actions VIP, promotions, liens privés |

**Risques de régression identifiés et parades**

1. *Prix* : le prix est lu à 6 endroits (page événement, création de réservation, accueil, carrousel, données Google, méta-description). Une seule fonction, `App\Support\Tarification`, calcule le prix appliqué ; le serveur recalcule toujours au moment de réserver.
2. *Réservations en cours* : elles gardent leur `montant` ; aucune migration ne touche aux lignes existantes (colonnes ajoutées, toutes facultatives).
3. *Événement privé* : la liste du site, le plan du site (sitemap), le carrousel et la page publique `/evenements/{slug}` excluent les événements privés. Un départ ne peut être réservé que depuis la page de son propre événement (contrôle serveur ajouté).
4. *VIP et paiements* : un paiement VIP est une réservation de type `vip`, sans place de car ni billet QR. `GererPlaces` et l'émission des billets l'ignorent : le contrôle des billets et le seuil des 50 % ne sont pas concernés.

## 2. Architecture retenue

### Module 1 — Promotions
- Table `promotions` : nom, description, type (`montant` / `pourcentage`), valeur, portée (`itineraire` / `commune` / `arrets`) et cibles, événement facultatif, début, fin, état (`brouillon` / `publiee` / `desactivee`), priorité.
- Statut affiché : **Brouillon**, **Programmée** (publiée, pas encore commencée), **Active**, **Expirée**, **Désactivée**. Calculé à partir des dates : rien à lancer à la fin d'une promotion, les prix normaux reviennent d'eux-mêmes.
- `reservations.prix_initial` et `reservations.promotion_id` : prix barré et promotion appliquée, figés à la réservation.

### Module 2 — Événements privés
- Colonnes `evenements.visibilite` (`public` / `prive`), `jeton_acces` (unique, 32 caractères aléatoires), `lien_actif`, `lien_expire_at`, `code_acces` (chiffré, facultatif).
- Adresse : `/evenements/acces/{jeton}`. Le droit d'accès est gardé dans la session du visiteur.

### Module 3 — Transport VIP
- `categories_vip` (berline, SUV, minibus…), `tarifs_vip` (prix par commune et/ou événement), `reservations_vip` (la demande, son statut, son véhicule, son chauffeur), `vehicules.categorie_vip_id`.
- Paiement : chaque paiement (total, acompte ou solde) est une `reservation` de type `vip` reliée par `reservation_vip_id`, payée par SasPay ou Wave comme aujourd'hui.

## 3. Utilisation (administration)

### Promotions — Ventes → Promotions
1. **Nouvelle promotion** : nom, description (visible par l'équipe), réduction en FCFA ou en %.
2. **Période** : début et fin. **État** : *Brouillon* (préparée, jamais appliquée), *Publiée* (appliquée pendant la période), *Désactivée* (coupée à la main).
3. **À quels tarifs ?** : un ou plusieurs itinéraires, une ou plusieurs communes de départ, ou des arrêts précis. Facultatif : limiter à un événement.
4. **Aperçu** : tableau « prix normal → prix promo » de chaque tarif à venir, avant d'enregistrer. Il signale les tarifs déjà couverts par une autre promotion et ceux ramenés au prix plancher.
5. Dans la liste : *Activer* / *Désactiver* en un clic, nombre de réservations faites avec la promotion. Une promotion utilisée ne peut plus être supprimée (désactivez-la).

**Règles de calcul**
- Pourcentage arrondi à la dizaine de francs inférieure (3 300 F −10 % = 2 970 F). Maximum 90 %.
- Le prix promo n'est jamais inférieur à **100 F** ni supérieur au prix normal.
- **Pas de cumul** : si plusieurs promotions visent le même tarif, la priorité la plus haute l'emporte ; à priorité égale, celle qui donne le prix le plus bas au client.
- Les prix de base (`depart_zone.prix`) ne sont jamais modifiés. À la fin de la période, les prix normaux reviennent d'eux-mêmes (rien à lancer).
- Une réservation garde le prix payé (`prix_unitaire`), le prix normal (`prix_initial`) et la promotion (`promotion_id`) : changer ou finir une promotion ne la touche pas.
- Le client voit le prix normal barré, le prix promo et le libellé de la remise sur la liste, la page de l'événement, le récapitulatif et le suivi.

### Événements privés — Catalogue → Événements
1. Dans la fiche de l'événement, section **Visibilité** : choisir *Privé*. Un lien secret est créé (32 caractères aléatoires) ; bouton **Copier le lien**.
2. Facultatif : date d'expiration du lien, **code d'accès** (stocké chiffré, demandé une fois par visiteur, 8 essais par minute).
3. Actions (fiche ou liste) : **Régénérer le lien** (l'ancien cesse de marcher aussitôt), **Désactiver / Réactiver le lien**, **Voir les réservations**.
4. Un événement privé n'apparaît ni dans la liste du site, ni dans la recherche, ni dans le carrousel, ni dans le plan du site (sitemap), ni via `/evenements/{slug}` (404). Sa page est marquée `noindex` et `robots.txt` exclut `/evenements/acces/`.
5. Dans la liste : badge « Privé · lien actif/inactif » et filtre *Visibilité*.

### Transport VIP — menu Transport VIP
1. **Catégories et tarifs** : une catégorie par type de véhicule (image, passagers maximum, description, conditions). Mode *Tarif affiché* (aller simple, aller-retour, prix à l'heure de mise à disposition, plus des tarifs particuliers par commune et/ou événement) ou *Toujours sur devis*. Le tarif le plus précis s'applique : événement + commune → commune → événement → tarif de base. Sans prix aller-retour : deux allers simples.
2. **Catalogue → Véhicules** : rattacher chaque véhicule utilisable à une catégorie VIP.
3. **Réglages → Transport privé (VIP)** : activer l'offre, validation de chaque demande avant paiement (recommandé), acompte en % (0 = paiement en une fois), délai pour payer, solde à régler au plus tard N heures avant le départ, conditions générales.
4. **Réservations VIP** (pastille = demandes à traiter) :
   - *Accepter* (prix final + message) → le client est invité à payer ;
   - *Envoyer un devis* → le client l'accepte depuis son suivi, puis paie ;
   - *Affecter* un véhicule et un chauffeur : la liste indique « libre » ou « OCCUPÉ (raison) » ; un chevauchement avec une autre course privée ou un départ en car est refusé (marge de 30 min autour de la course) ;
   - *Marquer terminée*, *Annuler* (motif envoyé au client ; si déjà payé, les paiements passent en « Remboursement à faire »), *Note interne*, *Voir les paiements*.
5. **Planning VIP** : semaine par semaine, courses privées et départs en car qui mobilisent un véhicule.

**Parcours client** : encart discret « Besoin de plus de confort ? » sur la page d'un événement (seulement si l'offre est active et une catégorie disponible) → `/transport-prive` : choix du véhicule, trajet, aller simple ou aller-retour, mise à disposition, nombre de personnes, contact, prix estimé en direct. Un visiteur non connecté garde sa demande pendant l'inscription. Suivi sur `/transport-prive/{ref}` (barre d'avancement, chauffeur, montants, paiement total ou acompte puis solde, annulation tant que rien n'est payé). Les demandes apparaissent aussi dans « Mes réservations ».

**Statuts** : Demande reçue → En attente de confirmation → Devis envoyé → En attente de paiement → Confirmée → Véhicule affecté → Terminée (ou Annulée).

## 4. Déploiement

Trois migrations, **ajouts uniquement** (nouvelles tables, colonnes facultatives avec valeur par défaut) : aucune ligne existante n'est modifiée ni supprimée.

| Migration | Contenu |
|---|---|
| `2026_12_09_100000_create_promotions` | table `promotions` ; `reservations.prix_initial`, `reservations.promotion_id` |
| `2026_12_09_110000_add_visibilite_aux_evenements` | `evenements.visibilite` (défaut `public`), `jeton_acces`, `lien_actif`, `lien_expire_at`, `code_acces` |
| `2026_12_09_120000_create_transport_vip` | tables `categories_vip`, `tarifs_vip`, `reservations_vip` ; `vehicules.categorie_vip_id` ; `reservations.reservation_vip_id`, `reservations.nature_paiement` |

```bash
php artisan down --retry=30          # facultatif, quelques secondes
php artisan migrate --force
php artisan optimize:clear
php artisan up
```

Tous les événements existants restent **publics** ; aucune promotion n'est active ; le transport VIP reste invisible tant qu'aucune catégorie n'est créée.

**Retour arrière** (si besoin, avant que les modules soient utilisés) : `php artisan migrate:rollback --step=3`, puis redéployer la version précédente. Attention : le retour arrière supprime les promotions, les liens privés et les réservations VIP créés entre-temps.

## 5. Tests

`tests/Feature/Lot28PromotionsTest.php` (11), `Lot28EvenementsPrivesTest.php` (7), `Lot28TransportVipTest.php` (12). Lancer : `php -d memory_limit=1G vendor/bin/pest`.

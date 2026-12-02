# Cotatrans : suivi de mission

Fichier de reprise : à lire en premier après toute interruption.

## Étape 0 : audit (2 décembre 2026)

- Lecture du code, des routes, des modèles, des actions de réservation et de paiement, de Filament, des e-mails et du gabarit public.
- Comparaison avec Mondialito Sports (Web Push, PWA, journal des e-mails, droits centralisés, anti double clic, paiement SasPay).
- Résultat : `docs/AUDIT.md` (constats, gravité, preuves, plan en lots).
- Aucun fichier du code modifié. Aucun test lancé. Aucune action sur le site en ligne.
- En attente de vos décisions (voir la section 8 de l'audit), notamment le mode de paiement.

## Décisions du propriétaire (2 décembre 2026)

- **Remboursement :** aucun remboursement, sauf si le voyage est annulé pour 50 % des participants ayant pris leur billet. Formulation exacte à confirmer avant de l'écrire dans les conditions de vente.
- **Carte du suivi chauffeur :** OpenStreetMap (gratuit), avec lien vers Google Maps ou Waze.
- **Paiement :** SasPay est choisi, avec la possibilité de basculer à tout moment vers l'ancien mode (lien Wave + capture + validation manuelle), car SasPay peut avoir des problèmes. Le bascule se règle dans l'administration, comme dans Mondialito (sans clé SasPay, l'ancien parcours reste actif).
- **Organisateurs :** l'argument de vente est que les organisateurs gagnent en public, car des participants abandonnent à cause d'un mauvais transport que Cotatrans corrige. Aucune commission n'est encore fixée.

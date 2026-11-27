# Banc de test

Un Dolibarr 24 jetable avec Inbox et InboxInsight, sur une base de test en mémoire (`inboxinsight_test`). Jamais une vraie base ni une vraie boîte : `seed.php` refuse toute autre base.

## Lancer

Depuis la racine du module :

```sh
test/install.sh        # monte les conteneurs, installe Dolibarr, active les modules, crée les données
test/install.sh down   # supprime tout (la base est en mémoire)
```

Il faut Docker, l'image `mariadb:11.8` et l'image `dolecommerce-web` (Dolibarr 24.0.2, à construire depuis `tools/dev/Dockerfile` du dépôt « Module Dolibarr E-Commerce »). Le dossier `../dolibarr_inbox` est monté en lecture seule comme `custom/inbox`.

- Back-office : http://localhost:8097/ ; Inbox : http://localhost:8097/custom/inbox/index.php
- `admin` / `inboxinsight-test` : tous les droits.
- `support` / `inboxinsight-test` : tiers, tickets et Inbox, sans les factures ni les commandes. Le bloc ne doit montrer ni chiffre d'affaires ni impayés.

## Données de test

- **Vol Libre des Aravis** (client) : factures sur six ans avec prix de revient, année en cours en hausse, une facture en retard, encours dépassé, paiements 20 jours après l'échéance, un avoir à utiliser, commandes, une expédition, devis, tickets, deux événements d'agenda (et un automatique, jamais montré), un projet avec opportunité, un contrat dont un service est expiré, une intervention, trois produits, un contact, une note privée, un mail non remis, une livraison en retard, un devis qui expire dans 6 jours, deux mails affectés.
- **Tissages du Rhône** (fournisseur) : factures avec un produit, une commande fournisseur dont la réception est en retard.
- Trois autres clients avec une facture chacun, pour le rang (le client de test est n° 2 sur 4).
- **École Parapente du Léman** (prospect) : contact en cours, potentiel élevé, rien d'autre encore.
- **Paul Durand** : expéditeur inconnu de Dolibarr.
- Une boîte « Contact (test) » et son index de mails, sans serveur de mail derrière.

Sans serveur de mail, Inbox ne peut pas lire le corps d'un mail : un mail seul ne s'ouvre pas. Une conversation de deux mails s'ouvre et charge le panneau. Ouvrir donc « Boucle automatique dure à fermer » (client) ou « Re: Question sur une sellette » (inconnu), puis le bouton Dolibarr de la bande de droite. Les messages « Le mail n'a pas pu être lu sur le serveur mail » sont attendus.

## Réponse du serveur seule

Après connexion dans le navigateur, le résumé d'un mail se lit à cette adresse (les numéros sont affichés à la fin de `install.sh`) :

```
http://localhost:8097/custom/inboxinsight/ajax/insight.php?mail=11&socid=1&contactid=1&from=camille.favre%40aravis-vol.example
```

Ce qu'Inbox passe au module se lit à `custom/inbox/ajax/dolibarr.php?action=panel&id=11` (clé `panels`).

## À vérifier après un changement

- Compte `admin` : les chiffres clés, toutes les sections, le graphe par année, les 12 derniers mois, le détail d'une barre au survol et au clavier (Tab).
- Panneau latéral à 300 px (fenêtre de 1280 px) : rien ne dépasse à droite, la fiche du tiers ouverte n'est pas coupée.
- Ouvrir et fermer une section : l'état est gardé au mail suivant. Un clic sur un des derniers mails y mène.
- Compte `support` : seulement échanges, tickets, fiche ; la page de réglages lui est refusée.
- Réglages (`custom/inboxinsight/admin/setup.php`, compte `admin`) : couper un interrupteur retire l'information du bloc au mail suivant, le rallumer la remet.
- Expéditeur inconnu : seulement les échanges avec l'adresse.
- Thème sombre, largeur d'un téléphone (feuille du bas), bandeau sur tablette, bloc replié.
- Aucune erreur dans la console du navigateur (hors lecture du corps des mails) ni dans `docker logs inboxinsight-test-web-1`.

Après une mise à jour d'Inbox, vérifier que le bloc complet s'affiche toujours. S'il ne reste que le résumé simple (pastilles, lignes, liens), Inbox range la réponse des blocs ailleurs : adapter `dataOf()` dans `js/inboxinsight.js`.

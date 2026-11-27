# InboxInsight : vue d'ensemble du tiers dans Inbox

Ce module complète le module Inbox de Thersane. Dans le panneau Dolibarr d'un mail (à droite, en bandeau sur tablette, en feuille sur téléphone), il ajoute un bloc « Vue d'ensemble » qui dit en un coup d'œil à qui on a affaire.

![Le bloc « Vue d'ensemble » dans le panneau Dolibarr d'un mail (données de test)](doc/apercu.png)

## Ce que le bloc montre

Le bloc est dessiné pour le panneau à sa largeur d'origine (300 px) : tout s'y lit sans défilement horizontal. Du haut vers le bas :

1. **Pastilles** : les alertes d'abord (adresse en échec de remise, factures en retard, encours autorisé dépassé, mauvais payeur, livraison ou réception fournisseur en retard, conversation qui attend une réponse, client inactif ou qui commande moins que d'habitude, services de contrat expirés, mails sans réponse, tiers fermé, devis qui expire, tickets ouverts, événement prévu, premier mail), puis la nature du tiers (client, prospect et son potentiel, fournisseur), son rang s'il est parmi les 10 premiers clients, ses catégories et « Refuse les mailings ».
2. **Chiffres clés** (quatre au plus) : chiffre d'affaires de l'année et son évolution, reste à payer, dernière commande, mail précédent ; pour un fournisseur, achats de l'année et factures à lui payer.
3. **Notes** de la fiche du tiers (privée puis publique), tronquées à 320 caractères.
4. **Sections**. Chacune se replie en une ligne (titre et résumé) ; son état est gardé dans le navigateur. L'icône à droite du titre ouvre la liste correspondante de Dolibarr.

Pour tout expéditeur, connu ou non de Dolibarr :

- **Échanges par mail** : mails par mois sur 12 mois, date du mail reçu précédent et du dernier envoyé (et par qui), nombre de mails reçus et envoyés, date du premier échange, depuis quand la conversation ouverte attend une réponse, notre délai de réponse habituel, à qui les mails de ce tiers sont affectés d'habitude, mails restés sans réponse de notre part, qui écrit chez le tiers, boîtes concernées, mails non remis à cette adresse, et les 5 derniers mails (un clic ouvre le mail dans Inbox).

Si l'expéditeur est un tiers de Dolibarr :

- **Chiffre d'affaires HT** : l'année en cours et son évolution par rapport à la même période de l'année précédente, un graphe par année (6 ans au plus, l'année en cours hachurée), les 12 derniers mois, puis les mêmes années en chiffres avec leur nombre de factures, le total facturé et la facture moyenne, le poids du client sur 12 mois (part du chiffre d'affaires et rang), la saisonnalité (part de chaque mois sur les années complètes, mois forts), la marge sur 12 mois (module Marges), les avoirs sur 24 mois.
- **Achats chez ce fournisseur** (si le tiers est fournisseur) : achats de l'année et de la précédente, total, dernière facture reçue, factures à payer, commandes en cours, réceptions en retard, produits les plus achetés chez lui.
- **Factures et paiements** : la dernière facture, le reste à payer, les impayés en retard (avec leurs références), l'encours face à la limite, les avoirs et acomptes à utiliser, le délai de paiement moyen et le retard moyen sur l'échéance.
- **Commandes** : la dernière (date, référence, montant), celles en cours (avec leurs références), les livraisons en retard et la prochaine prévue, ce qui reste à expédier, leur nombre et leur montant moyen, le rythme habituel entre deux commandes, la dernière expédition et son numéro de suivi.
- **Devis** : ceux ouverts, ceux dont la validité se termine dans les 15 jours ou est dépassée, le taux de signature, le dernier.
- **Tickets** : ceux ouverts (les trois derniers nommés), leur nombre, le dernier.
- **Agenda** : le prochain événement et le dernier (les événements automatiques de Dolibarr ne comptent pas).
- **Projets** : les projets ouverts (trois nommés), les opportunités en cours et leur montant.
- **Contrats** : contrats en service, prochaine échéance, services expirés non clos.
- **Interventions** : celles en cours, leur nombre, la dernière.
- **Produits les plus achetés** sur 24 mois.
- **Fiche et conditions** : statut de prospection et potentiel d'un prospect, client depuis quand, code client, commerciaux, fonction du contact, nombre de contacts, conditions et mode de règlement, remise habituelle, niveau de prix, TVA intracommunautaire.

Une section sans donnée n'apparaît pas. Les valeurs soulignées au survol ouvrent la liste ou la fiche de Dolibarr dans un nouvel onglet. Le chevron en haut à droite replie tout le bloc (seules les pastilles restent).

## Règles de calcul

- Chiffre d'affaires : factures validées ou payées, avoirs déduits. Les brouillons, les factures remplacées et les factures abandonnées ne comptent pas. Les acomptes ne comptent pas quand Dolibarr les traite comme des paiements (`FACTURE_DEPOSITS_ARE_JUST_PAYMENTS`), comme dans les statistiques de Dolibarr.
- Montants hors taxes, dans la devise principale. Le reste à payer et les impayés sont TTC, paiements et avoirs imputés déduits.
- Délai de paiement : de la date de la facture à son dernier paiement, sur les factures payées des 36 derniers mois (100 au plus). Un retard moyen de plus de 15 jours sur l'échéance donne l'alerte « Paie N j après l'échéance ».
- Client inactif : aucune facture depuis 12 mois. Commande moins que d'habitude : le temps écoulé depuis la dernière commande dépasse deux fois l'écart moyen entre les 12 dernières.
- Marge : prix de vente moins prix de revient gardé sur chaque ligne de facture, sur 12 mois ; elle n'est pas montrée si aucune ligne n'a de prix de revient.
- Mails sans réponse : mails reçus depuis notre dernier envoi, signalés à partir de deux.
- Délai de réponse : dans chaque conversation, du premier mail resté sans réponse à notre mail suivant ; médiane sur les 200 derniers mails, montrée à partir de deux réponses. Une conversation qui attend depuis 3 jours ou plus est signalée en haut.
- « Par qui » : l'utilisateur de Dolibarr quand le mail est parti d'Inbox, sinon le nom d'expéditeur du mail. « Traité d'habitude par » : les utilisateurs à qui les mails du tiers sont affectés dans Inbox.
- Livraison en retard : commande validée ou en cours d'expédition dont la date de livraison prévue est passée. Réception en retard : commande fournisseur commandée ou reçue en partie dont la date de livraison est passée.
- Poids et rang : chiffre d'affaires des 12 derniers mois comparé à celui de tous les tiers. Ce calcul lit les factures de tous les clients : il n'est fait que pour un utilisateur qui voit tous les tiers.
- Saisonnalité : part de chaque mois dans le chiffre d'affaires des années complètes du graphe (deux années et six factures au moins). Un mois fort pèse au moins 12,5 %, soit une fois et demie un mois moyen.
- Mails : ceux des boîtes que l'utilisateur peut lire. Les indésirables, la corbeille et les brouillons ne comptent pas ; un mail classé dans deux dossiers compte une fois. Un mail est « envoyé » s'il est dans un dossier Envoyés ou s'il part d'une adresse ou d'un domaine de nos boîtes. Pour un mail que nous avons écrit, le bloc porte sur son destinataire.

Ces seuils sont des constantes en tête de `class/inboxinsight.class.php`.

## Réglages

Chaque information se désactive dans les réglages du module : Configuration > Modules > InboxInsight > icône de réglages (`admin/setup.php`, réservé aux administrateurs). La page a trois groupes :

- **Haut du bloc** : chiffres clés, notes de la fiche.
- **Sections** : une par section du bloc.
- **Détails** : poids et rang du client, saisonnalité, marge, liste des derniers mails, délai de réponse, qui s'en occupe, mails non remis, délai de paiement, livraisons et expéditions, rythme des commandes, devis qui expirent, prospection.

Tout est affiché par défaut. Ce qui est désactivé n'est plus calculé du tout (ni ligne, ni alerte, ni requête), pour tous les utilisateurs ; le changement s'applique au prochain mail ouvert, sans recharger Inbox. Ce ne sont pas des droits : parmi ce qui reste activé, les droits de Dolibarr décident toujours de ce que chacun voit.

Un interrupteur coupé est une constante `INBOXINSIGHT_HIDE_<clé>` (liste des clés : `InboxInsight::settings()`). Une information ajoutée par une version future s'affiche donc sans réactiver le module.

## Droits

Le module n'a aucun droit propre et ne montre rien de plus que ce que l'utilisateur peut déjà voir dans Dolibarr :

- le mail doit être dans une boîte qu'il peut lire, sinon le bloc n'apparaît pas ;
- le tiers doit lui être accessible (droit « Lire les tiers », restriction des commerciaux comprise) ;
- chaque section demande son module activé et son droit : factures pour le chiffre d'affaires, les impayés et les produits, marges, commandes, expéditions, devis, tickets, agenda (sans le droit de lire les événements des autres, seulement les siens), projets (sans le droit de tous les lire, seulement les projets publics), contrats, interventions, catégories, factures et commandes fournisseurs.

Un utilisateur du support sans droit sur les factures voit donc les échanges, la fiche et les tickets, mais ni chiffre d'affaires ni impayés. Les notes de la fiche sont montrées à qui peut lire le tiers, comme sur sa fiche.

## Fonctionnement

Le module se branche par les extensions documentées par Inbox (`doc/dev/extend-application.md`). Il ne modifie aucun fichier d'Inbox et résiste donc à ses mises à jour.

- `class/actions_inboxinsight.class.php` : hook `inboxMailPanels`, qui déclare le bloc et l'adresse de son résumé.
- `admin/setup.php` : la page de réglages (un interrupteur par information).
- `ajax/insight.php` et `class/inboxinsight.class.php` : calculent le résumé (lecture seule) et le renvoient en JSON. Tous les textes sont traduits et mis en forme par le serveur.
- `js/inboxinsight.js` et `css/inboxinsight.css` (`module_parts` `inboxjs` et `inboxcss`) : dessinent le bloc complet à partir de ce JSON, avec les variables de style d'Inbox (thèmes clair, sombre, contraste, densité).

Inbox ne publie pas la réponse qu'il lit pour un bloc : le script la prend sur le panneau (propriété `_panels`). Si une version future d'Inbox la range ailleurs, le script ne fait rien et Inbox affiche lui-même le résumé simple que le serveur fournit aussi : six pastilles, quatre lignes de chiffres, trois liens. Rien ne casse, le bloc est seulement moins riche.

Deux autres points tiennent au fonctionnement d'Inbox et sont à revoir après une de ses mises à jour :

- le clic sur un des derniers mails passe par l'événement `inbox:mail:goto` d'Inbox, qui n'est pas documenté pour les modules ; s'il disparaît, le clic ne fait rien ;
- la fiche du tiers qu'Inbox ouvre dans le panneau latéral fait 320 px au moins et se trouvait coupée à droite dans un panneau de 300 px : le script la ramène à la largeur du panneau (`fitCards()` dans `js/inboxinsight.js`). C'est le seul ajustement du module sur un élément d'Inbox, à retirer quand Inbox le corrige.

## Installation

1. Copier le dossier dans `htdocs/custom/inboxinsight` (le dossier `test/` n'est pas utile en production).
2. Activer « InboxInsight » dans Configuration > Modules. Le module dépend d'Inbox et demande Dolibarr 23 ou plus.
3. Recharger la page d'Inbox.

Pour revenir en arrière, désactiver le module. Il ne crée ni table, ni droit ; ses seules constantes sont celles des informations désactivées dans ses réglages.

## Test

Le dossier `test/` contient un banc jetable : Dolibarr 24, Inbox et ce module sur une base de test en mémoire, avec des données de démonstration. Voir `test/README.md`.

## Licence

GPL v3 ou ultérieure, voir `LICENSE`. Ce module est indépendant de l'éditeur d'Inbox.

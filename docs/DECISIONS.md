# Journal des décisions

Chaque entrée est datée. Les valeurs marquées « à confirmer » sont des hypothèses de départ, révisables.

## 2026-11-30 — Cadrage

### Choix du sujet

Sujet 1, billetterie d'une salle de spectacle. Raison : la règle centrale (une place ne se vend qu'une fois, même en concurrence) se traite proprement au niveau de la base de données, se teste de façon déterministe et montre la maîtrise de l'intégrité des données.

### Stack

Symfony 7.4, PHP 8.2+, MySQL 8, Doctrine ORM et migrations, Twig. Les tests tournent sur MySQL, car les verrous et les `UPDATE` conditionnels ne se reproduisent pas avec SQLite.

### Hypothèses de départ

- Une seule salle de 400 places, mais le modèle permet d'en décrire plusieurs.
- Montants en centimes, devise unique : MAD.
- Paiement simulé derrière une interface `PaymentGateway` : succès, échec ou abandon.

### Questions à trancher de l'énoncé

| Question | Décision | Justification |
| --- | --- | --- |
| Le prix d'un billet vendu change-t-il si le tarif est modifié ? | Non. Le prix est copié sur le billet à la vente. | Un remboursement rend ce qui a été payé ; les recettes passées ne bougent pas. |
| Une représentation peut-elle utiliser une autre configuration de salle ? | Oui. Chaque représentation référence un `SeatingPlan`. La fosse debout est une zone dont les places sont générées sans position précise. | Un seul mécanisme de retenue pour le plan assis et la fosse. |
| Que devient une place dont le paiement n'aboutit pas ? | Elle redevient libre immédiatement ; si le client abandonne, à l'expiration de la retenue. | Une place bloquée par un paiement mort est une recette perdue. |
| Que deviennent les billets si une représentation est annulée ? | Remboursement intégral automatique, billets invalidés, ventes fermées. | Le client n'a rien à demander ; l'opération est rejouable sans double remboursement (clé d'idempotence). |
| Qui peut vendre à quel tarif ? | Plein, réduit et groupe : tous les rôles. Invitation : guichetier et administrateur, avec motif obligatoire. Contrôle côté serveur (Voter Symfony). | Masquer un bouton ne protège rien ; le contrôle doit être testable. |

### Valeurs paramétrables (à confirmer)

| Paramètre | Valeur de départ |
| --- | --- |
| Délai d'annulation par le client | 48 h avant la représentation |
| Seuil du tarif groupe | 10 billets |
| Durée de la retenue d'une place | 10 minutes |

Ce sont des paramètres de configuration, pas des constantes dans le code.

### Usage de l'IA

Le cahier des charges et une partie du code sont produits avec un assistant IA. Les traces d'usage sont conservées pour le bonus.


## 2026-11-30 — Niveau 1 : modèle et back-office

- **Mots réservés MySQL 8** : la table de `Order` s'appelle `orders`, celle de `User` `app_user`, et la colonne du rang d'une place `row_label` (`row` est réservé depuis MySQL 8.0.2).
- **Fosse debout** : une `Zone` porte un indicateur `standing`. Ses places sont de vraies lignes `Seat` sans coordonnées (x/y nuls), ce qui permet de réutiliser le même mécanisme de retenue que pour les places assises.
- **Tarif réservé au personnel** : `Tariff.staffOnly` (invitation). Le contrôle est fait côté serveur au niveau 2/3 (Voter), pas seulement dans l'interface.
- **Génération des places d'une représentation** : `PerformanceSeatGenerator` crée en une requête SQL (`INSERT IGNORE … SELECT`) une ligne libre par place du plan choisi. Il est appelé par les fixtures et à la création d'une représentation dans le back-office. Changer le plan d'une représentation déjà créée n'est pas géré (hors périmètre).
- **Commandes et billets en lecture seule dans le back-office** : leurs changements d'état passeront uniquement par les services métier du niveau 2, afin de ne jamais contourner les règles (double vente, remboursement).
- **Rôles** : `ROLE_CLIENT` < `ROLE_BOX_OFFICE` < `ROLE_ADMIN` (hiérarchie dans `security.yaml`). Le back-office `/admin` exige `ROLE_ADMIN`.
- **Comptes de démonstration** (mots de passe de développement uniquement) : `admin@billetterie.local` / `admin123`, `guichet@billetterie.local` / `guichet123`, `client1@billetterie.local` / `client123`.
- **Nettoyage Docker** : suppression du service PostgreSQL ajouté par la recette Doctrine ; seul MySQL 8 est utilisé.

## 2026-12-01 — Niveau 2 : règles métier

- **Retenue d'une place (R1, R2)** : `SeatHoldService::hold()` fait un `UPDATE` conditionnel sur `performance_seat` (place libre, ou retenue expirée, ou retenue du même client). Le nombre de lignes modifiées est comparé au nombre de places demandées : si une seule manque, la transaction est annulée (tout ou rien). C'est la base qui tranche entre deux clients simultanés, pas le code applicatif.
- **Jeton de retenue** : chaque client est identifié par un jeton (identifiant de session au niveau 3). Un client peut renouveler sa propre retenue. La durée est le paramètre `app.hold_duration_minutes` (10 minutes).
- **Retenues expirées** : une retenue expirée compte déjà comme libre dans l'`UPDATE` de retenue, donc rien ne bloque si la tâche de nettoyage ne tourne pas. La commande `app:holds:release-expired` remet quand même les statuts à jour (filet de sécurité).
- **Paiement (R3, R4)** : `CheckoutService` verrouille les places (`SELECT … FOR UPDATE`), vérifie que la retenue est valide, calcule les prix, puis émet les billets ou libère les places, le tout dans une seule transaction. Un paiement refusé libère immédiatement les places et annule la commande ; pour réessayer, le client doit retenir de nouveau ses places.
- **Rejeu d'un paiement** : la clé d'idempotence est un hachage de (représentation, jeton, places). Valider deux fois le même paiement renvoie la même commande. Un paiement échoué reçoit une clé aléatoire pour ne pas empêcher une nouvelle tentative.
- **Une commande = une représentation** : le panier d'une commande ne mélange pas plusieurs représentations.
- **Remboursement (R5 à R8)** : toutes les annulations passent par `RefundService::refundOrder()`, qui verrouille la commande. Une deuxième demande renvoie le remboursement existant (clé `refund-order-{id}`) au lieu d'en créer un second. Le client peut annuler jusqu'à `app.client_cancel_hours` (48 h) avant la représentation ; le personnel peut annuler jusqu'au début, avec un motif obligatoire.
- **Billet déjà utilisé** : non remboursable individuellement ; remboursé quand même si la représentation est annulée.
- **Tarifs (R9)** : `TariffPolicy` applique les droits côté serveur (invitation réservée au personnel, avec motif ; tarif groupe à partir du seuil porté par le tarif lui-même, 10 billets dans les fdocker compose up --build -d
ixtures). Le seuil du tarif groupe reste donc dans `Tariff.groupThreshold` et non en paramètre de configuration.
- **Paiement simulé** : `PaymentGatewayInterface` isole le prestataire ; `SimulatedPaymentGateway` réussit toujours sauf après `failNext()`.
- **Tests** : ils tournent sur MySQL (`bin/test.sh`). La concurrence est testée avec deux connexions dans le même test, ordre contrôlé, plutôt qu'avec des processus parallèles instables.
- **Compte de lignes MySQL** : `UPDATE` renvoie le nombre de lignes modifiées, pas trouvées. Renouveler sa propre retenue dans la même seconde renvoyait 0, détecté par un test. `SeatHoldService` vérifie maintenant l'état final (places appartenant au jeton) dans la même transaction, au lieu de se fier au compte de l'UPDATE.
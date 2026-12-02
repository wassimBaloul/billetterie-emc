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
- **Tarifs (R9)** : `TariffPolicy` applique les droits côté serveur (invitation réservée au personnel, avec motif ; tarif groupe à partir du seuil porté par le tarif lui-même, 10 billets dans les fixtures). Le seuil du tarif groupe reste donc dans `Tariff.groupThreshold` et non en paramètre de configuration.
- **Paiement simulé** : `PaymentGatewayInterface` isole le prestataire ; `SimulatedPaymentGateway` réussit toujours sauf après `failNext()`.
- **Tests** : ils tournent sur MySQL (`bin/test.sh`). La concurrence est testée avec deux connexions dans le même test, ordre contrôlé, plutôt qu'avec des processus parallèles instables.
- **Compte de lignes MySQL** : `UPDATE` renvoie le nombre de lignes modifiées, pas trouvées. Renouveler sa propre retenue dans la même seconde renvoyait 0, détecté par un test. `SeatHoldService` vérifie maintenant l'état final (places appartenant au jeton) dans la même transaction, au lieu de se fier au compte de l'UPDATE.
## 2026-12-01 — Niveau 3 (partie 1/2) : parcours d'achat

- **Jeton de retenue en session** : `HoldTokenProvider` garde un jeton aléatoire en session. Le client choisit ses places sans être connecté ; la connexion n'est exigée qu'au paiement, et la session (donc le jeton et les places retenues) survit à la connexion.
- **Une sélection remplace la précédente** : à chaque validation, les retenues du client sont libérées puis les nouvelles sont retenues d'un bloc (tout ou rien). Entre les deux, quelqu'un d'autre peut prendre une place : dans ce cas le client est prévenu et la page est rechargée avec l'état réel du plan.
- **Zone debout** : le client choisit une quantité ; le serveur sélectionne lui-même des places libres de la zone. Si une place est prise entre la lecture et la retenue, il relit et réessaie jusqu'à 3 fois.
- **Limite de 20 places par commande** (constante `PerformanceController::MAX_SEATS`), pour éviter qu'un client bloque toute la salle.
- **Tarifs réservés au personnel** : jamais proposés dans le parcours en ligne. L'invitation passera par l'écran de vente au guichet (avec motif obligatoire). Le serveur les refuse de toute façon (`TariffPolicy`).
- **Accès aux commandes** : `OrderVoter` n'autorise que le client propriétaire et le personnel ; un autre client reçoit un refus, même s'il devine l'adresse.
- **Billet en PDF** : 210 × 100 mm, une page par billet (dompdf), avec le QR code en SVG embarqué. Le QR code ne contient que le jeton aléatoire du billet (48 caractères hexadécimaux), aucune donnée personnelle ; la validation à l'entrée consiste à retrouver ce jeton en base. Le client peut télécharger un billet, ou tous les billets d'une commande dans un seul PDF. Un billet annulé ou utilisé n'est plus téléchargeable.
- **Dépendances** : `bacon/bacon-qr-code` (QR code) et `dompdf/dompdf` (PDF), toutes deux en PHP pur : aucune extension graphique (gd, imagick) n'est requise dans l'image Docker. Le cache des polices de dompdf est écrit dans `var/cache`, car le serveur web ne peut pas écrire dans `vendor/`. `endroid/qr-code` a été écarté : sa dernière version exige PHP 8.5, alors que le projet tourne sur PHP 8.3.
- **Redirection après connexion** : suppression de `default_target_path: /admin`. Un client qui se connecte revient à la page demandée (ou à l'accueil) au lieu d'être refusé sur l'administration.


## 2026-12-01 — Niveau 3 (2/2) : comptes clients et annulation en ligne

- **Inscription** : un visiteur obtient toujours le rôle `ROLE_CLIENT`, jamais un rôle de guichetier ou d'administrateur. L'adresse e-mail est normalisée en minuscules et doit être unique (vérification applicative, plus la contrainte unique de la base pour deux inscriptions simultanées). Mot de passe de 8 caractères minimum, stocké haché. Le client est connecté juste après l'inscription : la session, et donc les places qu'il avait retenues, est conservée.
- **Une seule source pour la règle des 48 h** : `RefundService::customerCancelDeadline()` calcule la date limite. L'écran s'en sert pour afficher ou masquer le bouton « Annuler », et `cancelByCustomer()` s'en sert pour refuser. Masquer un bouton ne protège rien : le contrôle réel reste côté serveur, et les deux ne peuvent pas diverger.
- **Annulation en ligne** : réservée au client propriétaire de la commande (`cancelByCustomer` le revérifie), protégée par un jeton CSRF propre à chaque commande, avec confirmation avant envoi. Le remboursement est intégral et les places sont libérées pour la vente.
- **Traçabilité de l'IA** : les commits du niveau 3 (de `12840fd` à `a3d5033`) ont été écrits avec l'assistance de Claude mais ont été validés sans le trailer `Co-authored-by`. L'historique n'étant pas réécrit, cette note le signale ; le trailer est de nouveau utilisé à partir d'ici.
- **Pas de `.env` dans le dépôt** : `.env` est ignoré par Git. Les valeurs de développement de Symfony (URL de base de données, sans secret) sont dans `.env.dist`, que Symfony charge automatiquement quand `.env` n'existe pas : un clone neuf démarre sans rien créer. Les surcharges locales vont dans `.env.local` (ignoré). `.env.example` documente les variables de Docker Compose. Les anciennes versions de `.env` restent dans l'historique, qu'on ne réécrit pas : elles ne contiennent que les identifiants de développement (`app`/`app`), aucun secret.


## 2026-12-02 — Niveau 3 (fin) : tableau de bord et guichet

- **Définitions des chiffres, identiques partout** (`DashboardStatsService`) : une place est *vendue* si sa ligne `performance_seat` est au statut « sold » (une place seulement retenue ne compte pas) ; la *recette* est la somme du prix figé des billets valides ou utilisés ; le *taux de remplissage* est places vendues / places de la représentation. Un remboursement annule les billets : il fait donc baisser les recettes et le remplissage, et le montant remboursé est affiché à part.
- **Requêtes SQL d'agrégation plutôt que boucles Doctrine** : un tableau de bord qui charge toutes les entités ralentit avec les ventes. Les montants restent des entiers (centimes) jusqu'à l'affichage.
- **Page `/admin/statistiques`, réservée à l'administrateur** : le tableau de bord EasyAdmin redirige vers elle. Le guichetier n'y a pas accès (il voit le guichet, pas les recettes).
- **Guichet** (`/guichet`, `ROLE_BOX_OFFICE` ou plus) : il réutilise le plan de salle et le mécanisme de retenue de la vente en ligne (avec `?guichet=1`), puis ouvre un écran de paiement propre au personnel. Le contrôle d'accès est double : `access_control` dans `security.yaml` et `#[IsGranted]` sur le contrôleur.
- **Tarifs au guichet** : tous les tarifs sont proposés, invitation comprise (`TariffOptionsProvider`, partagé avec la vente en ligne). Le motif reste obligatoire pour une invitation et est vérifié côté serveur par `TariffPolicy`, pas seulement par le formulaire.
- **Vente anonyme** : sans adresse e-mail, la commande n'a pas de client (`customer` nul) ; le guichetier est enregistré dans `soldBy` et le canal est `box_office`. Avec une adresse, la commande est rattachée au compte existant (aucun compte n'est créé à sa place).
- **Annulation au guichet** : `RefundService::cancelByStaff()`, motif obligatoire, possible jusqu'au début de la représentation, remboursement intégral et places libérées ; l'écran de commande propose ce formulaire au personnel et le bouton client aux seuls clients.


## 2026-12-02 — Niveau 4 : synchronisation Google Sheets

- **Instantané complet plutôt que ajout de lignes** : à chaque passage, les onglets « Ventes » (une ligne par billet) et « Synthèse » (totaux, remplissage et recettes par représentation) sont réécrits en entier. Relancer la synchronisation ne peut ni dupliquer une vente ni en oublier une, et une annulation ou un remboursement se répercutent seuls. Pour quelques milliers de billets, le coût est négligeable ; au-delà, on passerait à une synchronisation incrémentale.
- **Sans intervention manuelle** : le service Docker `worker` lance chaque minute `app:holds:release-expired` puis `app:sheets:sync`. Le délai maximal avant qu'une vente apparaisse dans la feuille est donc d'environ une minute. Choix d'une boucle simple plutôt que de Messenger/Scheduler : une dépendance et un processus de moins, et la commande reste lançable à la main.
- **Écriture avant effacement** : l'onglet est d'abord écrit, puis le surplus (anciennes lignes devenues inutiles) est effacé. La direction ne voit jamais une feuille vide pendant la mise à jour.
- **Valeurs écrites en `RAW`** : Google n'interprète rien. Un titre de spectacle commençant par `=` ne peut donc pas devenir une formule (injection de formule).
- **Aucune donnée personnelle exportée** : ni nom ni e-mail de client. La direction a besoin de chiffres ; la feuille est partagée plus largement que la base.
- **Mêmes définitions que le tableau de bord** : l'onglet « Synthèse » appelle `DashboardStatsService`, il ne recalcule rien de son côté. Les billets annulés restent visibles dans « Ventes » avec leur statut, mais ne comptent pas dans les recettes.
- **Pas de bibliothèque Google** : `symfony/http-client` suffit (jeton JWT signé RS256 par le compte de service, puis trois appels à l'API v4). Moins de code tiers, et testable sans réseau grâce à `MockHttpClient`.
- **Secrets** : la clé JSON du compte de service vit dans `secrets/google-service-account.json`, ignoré par Git ; seul l'identifiant du classeur (`GOOGLE_SHEETS_ID`) est une variable d'environnement. L'identifiant ne donne aucun accès sans la clé.
- **Facultatif** : sans identifiant ou sans clé, la commande l'indique et sort sans erreur ; l'application fonctionne sans Google. Une erreur Google (droits, réseau) est affichée sans le contenu de la clé et n'arrête pas le `worker`.


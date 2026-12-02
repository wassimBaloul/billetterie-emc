# Installation

Tout tourne dans Docker : il n'y a rien d'autre à installer (ni PHP, ni MySQL, ni Composer).

## Prérequis

- Docker et Docker Compose v2 (`docker compose version`)
- Les ports **8080** (application) et **3307** (MySQL, accessible en local uniquement) libres ; sinon voir « Dépannage »

## Démarrage

```bash
git clone https://github.com/wassimBaloul/billetterie-emc.git
cd billetterie-emc
docker compose up --build -d
```

Au premier démarrage, le conteneur `php` installe les dépendances, applique les migrations et charge les données de démonstration (une seule fois). **Comptez 2 à 4 minutes** ; suivez l'avancement avec :

```bash
docker compose logs -f php
```

L'application est prête quand les journaux affichent `fpm is running`. Ouvrez ensuite http://localhost:8080.

Aucun fichier à créer : les valeurs par défaut (base `billetterie`, utilisateur `app`) sont dans `docker-compose.yml`. Pour les changer : `cp .env.example .env.docker`, éditer, puis `docker compose --env-file .env.docker up -d`.

> Sous Fedora/RHEL (SELinux), les volumes utilisent déjà l'option `:z`. Si Docker se plaint d'un accès refusé sur un dossier du projet, vérifiez que vous lancez la commande depuis la racine du dépôt.

## Comptes de démonstration

Mots de passe de développement uniquement, créés par les fixtures.

| Rôle | Adresse | Mot de passe | Accès |
| --- | --- | --- | --- |
| Client | `client1@billetterie.local` | `client123` | achat, mes commandes, annulation |
| Guichetier | `guichet@billetterie.local` | `guichet123` | `/guichet` : vente au guichet, invitations, annulation avec motif |
| Administrateur | `admin@billetterie.local` | `admin123` | `/admin` (back-office), `/admin/statistiques` (tableau de bord), guichet |

## Parcours de vérification (5 minutes)

1. Sans être connecté : http://localhost:8080, ouvrir une représentation, cliquer deux places, « Continuer ».
2. Se connecter en client : choisir un tarif par place, « Payer » ; les billets s'affichent avec leur QR code, téléchargeables en PDF.
3. « Mes commandes » : annuler la commande (remboursement intégral, places libérées).
4. En guichetier : `/guichet` → « Vendre » → choisir des places → tarif « Invitation » avec un motif ; essayer sans motif (refusé). Laisser l'e-mail vide pour une vente anonyme.
5. En administrateur : `/admin/statistiques` (remplissage par représentation et par zone, recettes par tarif et par canal) et `/admin` (gestion des salles, spectacles, tarifs, prix).

## Tests

Les conteneurs doivent tourner (`docker compose up -d`). Les tests utilisent MySQL (base dédiée `billetterie_test`, créée automatiquement) :

```bash
bin/test.sh                                   # toute la suite
bin/test.sh --filter CheckoutServiceTest      # une classe
```

## Synchronisation Google Sheets (facultative)

Sans configuration, l'application fonctionne normalement et la commande `app:sheets:sync` indique simplement qu'elle n'est pas configurée. Pour l'activer :

1. Dans Google Cloud Console : créer un projet, activer l'**API Google Sheets**, créer un **compte de service** et télécharger sa clé JSON.
2. Enregistrer la clé sous `secrets/google-service-account.json` à la racine du projet. Ce dossier est ignoré par Git : **la clé ne doit jamais être commitée.**
3. Créer une feuille Google Sheets et la partager, en **Éditeur**, avec l'adresse `client_email` de la clé. Partager aussi la feuille avec la direction.
4. Copier l'identifiant de la feuille (dans l'URL, entre `/d/` et `/edit`) dans `.env.docker` : `GOOGLE_SHEETS_ID=...` (`cp .env.example .env.docker` si le fichier n'existe pas).
5. `docker compose --env-file .env.docker up -d`

Le service `worker` met alors la feuille à jour **chaque minute** (onglets « Ventes » et « Synthèse »). Test immédiat : `docker compose exec php php bin/console app:sheets:sync`.

Erreurs fréquentes : `HTTP 403` = feuille non partagée avec le compte de service, ou API Sheets non activée ; `HTTP 404` = mauvais identifiant ; `Clé du compte de service illisible` = fichier absent ou mal nommé.

## Commandes utiles

```bash
docker compose exec php php bin/console app:holds:release-expired   # libère les retenues expirées
docker compose exec php php bin/console app:sheets:sync             # synchronise la feuille
docker compose down                                                 # arrête (données conservées)
docker compose down -v                                              # arrête et efface la base
```

## Dépannage

- **Page blanche ou 502 juste après le démarrage** : l'installation des dépendances n'est pas terminée ; attendre `fpm is running` dans `docker compose logs php`.
- **Erreur « port is already allocated »** (8080 ou 3307 déjà pris, souvent par une autre copie du projet) : arrêter l'autre copie (`docker compose down`), ou choisir d'autres ports : `APP_PORT=8081 DB_HOST_PORT=3308 docker compose up --build -d` (l'application est alors sur http://localhost:8081).
- **Repartir de zéro** : `docker compose down -v`, supprimer le dossier `vendor/` et `var/`, puis relancer `docker compose up --build -d`.
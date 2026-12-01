# Billetterie d'une salle de spectacle

PFE Challenge EMC, **Sujet 1**. Billetterie en ligne et au guichet pour une salle de 400 places, construite avec Symfony 7.4 et MySQL 8.

> État : en cours de développement. Ce README est mis à jour à chaque niveau atteint.

## Niveaux

| Niveau | Contenu | État |
| --- | --- | --- |
| 1 | Modèle de données, migrations, fixtures, back-office | Fait |
| 2 | Règles métier, concurrence, annulation et remboursement, tests | Fait
| 3 | Comptes, parcours d'achat, billet PDF avec QR code, tableau de bord | En cours : parcours d'achat fait (catalogue, plan de salle, paiement, billets PDF) ; comptes, guichet et tableau de bord à venir |
| 4 | Synchronisation Google Sheets | À faire |
| 5 | Docker et `INSTALL.md` | Docker en place, `INSTALL.md` à faire |

## Lancer le projet

Prérequis : Docker et Docker Compose.

```bash
docker compose up --build
```

L'application est servie sur http://localhost:8080. Au démarrage, le conteneur PHP installe les dépendances, applique les migrations et charge les données de démonstration une seule fois (dès que Doctrine et les fixtures sont ajoutés au projet).

La configuration par défaut est dans `docker-compose.yml` ; `.env.example` liste les variables modifiables.

## Documentation

- [Modèle de données](docs/MODELE.md)
- [Journal des décisions](docs/DECISIONS.md)

## Stack

Symfony 7.4, PHP 8.3, MySQL 8, Doctrine ORM et migrations, Twig, Nginx.

# Modèle de données

Billetterie d'une salle de spectacle de 400 places. Ce document décrit le modèle et explique les choix non évidents. Les décisions datées sont dans [DECISIONS.md](DECISIONS.md).

## Diagramme

```mermaid
erDiagram
    Venue ||--o{ SeatingPlan : has
    SeatingPlan ||--o{ Zone : contains
    Zone ||--o{ Seat : contains
    Event ||--o{ Performance : schedules
    SeatingPlan ||--o{ Performance : used_by
    Performance ||--o{ PerformanceSeat : exposes
    Seat ||--o{ PerformanceSeat : instance_of
    Performance ||--o{ PriceRule : prices
    Zone ||--o{ PriceRule : priced_in
    Tariff ||--o{ PriceRule : applies
    User ||--o{ Order : places
    Order ||--o{ Ticket : contains
    PerformanceSeat ||--o| Ticket : sold_as
    Tariff ||--o{ Ticket : priced_by
    Order ||--o{ Payment : paid_by
    Payment ||--o{ Refund : refunded_by
```

## Entités

| Entité | Rôle | Champs clés |
| --- | --- | --- |
| `Venue` | La salle | nom, adresse |
| `SeatingPlan` | Configuration de salle réutilisable (assise, fosse debout) | salle, nom |
| `Zone` | Regroupement de places (Orchestre, Balcon…) | plan, nom, ordre |
| `Seat` | Une place physique | zone, rang, numéro, coordonnées x/y ; unique (zone, rang, numéro) |
| `Event` | Concert, pièce, conférence | titre, type, description |
| `Performance` | Une représentation d'un événement | événement, plan, date/heure, statut |
| `Tariff` | Plein, réduit, groupe, invitation | code, libellé, seuil de groupe, justificatif requis |
| `PriceRule` | Prix d'un tarif pour une zone d'une représentation | représentation, zone, tarif, montant en centimes |
| `PerformanceSeat` | État d'une place pour une représentation | représentation, place, statut, expiration de la retenue, commande ; unique (représentation, place) |
| `Order` | Commande | utilisateur, canal, statut, total, dates |
| `Ticket` | Billet émis | commande, place, tarif, prix figé, jeton QR, statut |
| `Payment`, `Refund` | Paiement simulé et remboursement | commande, montant, statut, clé d'idempotence |
| `User` | Compte | email, mot de passe haché, rôles |

## Choix non évidents

### Pourquoi une table `PerformanceSeat`

Une place physique (`Seat`) est la même pour toutes les représentations, mais son état (libre, retenue, vendue) dépend de la représentation. On crée donc une ligne par place et par représentation quand celle-ci est programmée (400 lignes pour la salle actuelle).

C'est cette ligne qu'on fait passer de libre à retenue puis vendue, par un `UPDATE` conditionnel et atomique. La double vente devient impossible au niveau de la base de données, sans dépendre d'un contrôle applicatif qu'une requête concurrente pourrait contourner. Une contrainte d'unicité sur (représentation, place) garantit en plus qu'une même place n'existe qu'une fois par représentation.

Une contrainte unique directement sur `Ticket (représentation, place)` ne convient pas : un billet annulé garde sa ligne pour l'historique, et MySQL n'a pas d'index unique partiel pour ignorer les billets annulés.

### Pourquoi le prix est figé sur le billet

`Ticket` copie le montant au moment de la vente. Modifier un tarif ensuite ne touche que les ventes futures. Un remboursement rend ce qui a été payé, et les recettes passées ne changent pas.

### Pourquoi `SeatingPlan` sépare la salle de ses configurations

Une représentation référence un plan de salle. Un concert avec fosse debout utilise un autre plan que le plan assis, dont la fosse est une zone aux places générées sans position précise. Le même mécanisme de retenue sert aux deux cas.

### Montants et devise

Les montants sont des entiers en centimes, dans une devise unique (MAD). On évite ainsi les erreurs d'arrondi des flottants.

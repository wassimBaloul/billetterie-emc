#!/bin/sh
# Lance les tests dans le conteneur php, sur une base dédiée (billetterie_test).
# Prérequis : docker compose up -d (les conteneurs php et db doivent tourner).
# Usage : bin/test.sh [options PHPUnit]    ex. bin/test.sh --filter CheckoutServiceTest
set -e

# Le compte root de MySQL peut créer la base de test ; l'URL de l'environnement dev est remplacée.
run() {
    docker compose exec \
        -e APP_ENV=test \
        -e "DATABASE_URL=mysql://root:root@db:3306/billetterie?serverVersion=8.0&charset=utf8mb4" \
        php "$@"
}

run php bin/console doctrine:database:create --if-not-exists
run php bin/console doctrine:migrations:migrate --no-interaction
run php bin/phpunit "$@"

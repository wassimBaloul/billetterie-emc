#!/bin/sh
# Prépare l'application au démarrage du conteneur PHP :
# dépendances, migrations, puis données de démonstration (une seule fois).
set -e

cd /var/www/html
mkdir -p var

if [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist
fi

# Doctrine n'est pas encore installé au tout début du projet : on l'ignore alors.
if [ -f config/packages/doctrine.yaml ]; then
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    if [ "${LOAD_FIXTURES:-1}" = "1" ] && [ ! -f var/.fixtures-loaded ] \
        && ls migrations/*.php >/dev/null 2>&1 \
        && php bin/console list --raw | grep -q '^doctrine:fixtures:load'; then
        php bin/console doctrine:fixtures:load --no-interaction
        touch var/.fixtures-loaded
    fi
fi

exec "$@"

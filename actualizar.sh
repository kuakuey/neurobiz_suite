#!/usr/bin/env bash
# Baja los cambios de git y deja el CRM al día: PHP, Node, CSS, migraciones y caché.
# Úsalo desde la raíz: ./actualizar.sh
set -euo pipefail
cd "$(dirname "$0")"

# El pull puede traer una versión nueva de este archivo. Se vuelve a ejecutar
# para que los pasos de abajo sean los que acaban de llegar.
if [ "${1:-}" != "--seguir" ]; then
    git pull
    exec "$0" --seguir
fi

composer install --no-interaction --prefer-dist
npm ci
npm run build

php artisan migrate --force
php artisan optimize:clear
php artisan storage:link
php artisan queue:restart

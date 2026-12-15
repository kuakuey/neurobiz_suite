#!/usr/bin/env bash
# Baja los cambios de git y deja el CRM al día: PHP, Node, CSS, migraciones y caché.
# Comando rápido: composer actualizar
set -euo pipefail

SOURCE="${BASH_SOURCE[0]}"
ROOT="$(cd "$(dirname "$SOURCE")" && pwd)"
cd "$ROOT"

# El pull puede traer una versión nueva de este archivo. Se vuelve a ejecutar
# con la ruta completa: Composer llama `bash actualizar.sh` y $0 no está en el PATH.
if [ "${1:-}" != "--seguir" ]; then
    git pull
    exec bash "$ROOT/actualizar.sh" --seguir
fi

composer install --no-interaction --prefer-dist --no-progress
npm install --no-audit --no-fund
npm run build

php artisan migrate --force
php artisan optimize:clear
php artisan storage:link
php artisan queue:restart

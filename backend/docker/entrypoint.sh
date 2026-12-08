#!/bin/sh
set -eu

# Banco escolhido por DB_DRIVER: sqlite (arquivo) ou mysql (serviço db do compose).
DB_DRIVER="${DB_DRIVER:-sqlite}"

if [ "$DB_DRIVER" = "sqlite" ]; then
    DB_PATH="${DB_PATH:-/var/lib/crud-pessoas/clinica.sqlite}"
    export DB_PATH
    DB_DIR="$(dirname "$DB_PATH")"

    mkdir -p "$DB_DIR"
    touch "$DB_PATH"
fi

# Cria as tabelas caso ainda não existam (idempotente; no MySQL espera o banco subir).
php /var/www/html/bin/init-db.php

# Dados de demonstração, só quando o banco está vazio. SEED=0 desliga.
php /var/www/html/bin/seed.php

if [ "$DB_DRIVER" = "sqlite" ]; then
    # O Apache roda como www-data, então garante escrita no arquivo do SQLite.
    chown -R www-data:www-data "$DB_DIR"
fi

exec docker-php-entrypoint apache2-foreground

#!/bin/sh
# Prepares storage and the database, then runs the given command.
set -e

cd /var/www/clicktrack
mkdir -p storage/database storage/logs storage/cache

if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data storage
    su -s /bin/sh www-data -c "php cli/migrate.php"
else
    php cli/migrate.php
fi

exec "$@"

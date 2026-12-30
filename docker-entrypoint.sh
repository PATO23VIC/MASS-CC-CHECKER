#!/bin/sh
set -eu

port="${PORT:-8080}"
case "$port" in
    ''|*[!0-9]*)
        echo "PORT must be a valid port number" >&2
        exit 1
        ;;
esac
if [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; then
    echo "PORT must be between 1 and 65535" >&2
    exit 1
fi

sed -ri "s/Listen 80/Listen ${port}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \\*:80>/<VirtualHost *:${port}>/" /etc/apache2/sites-available/000-default.conf

data_directory="${SEQUENCER_DATA_DIR:-/data}"
mkdir -p "$data_directory"
chown www-data:www-data "$data_directory"
chmod 0700 "$data_directory"

exec apache2-foreground

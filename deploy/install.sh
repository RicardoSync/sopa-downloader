#!/usr/bin/env bash
# Instala Sopa Downloader en el servidor:
#   - permisos de .env y storage/
#   - aria2 y el worker (sincronización + avisos de Telegram) como servicios systemd (usuario www-data)
#   - alias de Apache que solo expone public/
#
# Uso:  sudo bash deploy/install.sh
set -euo pipefail

if [[ $EUID -ne 0 ]]; then
    echo "Ejecuta con sudo: sudo bash deploy/install.sh" >&2
    exit 1
fi

BASE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OWNER="$(stat -c %U "$BASE")"
cd "$BASE"

echo "→ Proyecto: $BASE (dueño: $OWNER)"

command -v aria2c >/dev/null || { echo "→ Instalando aria2"; apt-get update -qq && apt-get install -y aria2; }
command -v php >/dev/null || { echo "✘ Falta PHP (php-cli, php-mysql, php-curl)" >&2; exit 1; }

# Primer despliegue desde un clon: crear .env con secretos aleatorios
if [[ ! -f .env ]]; then
    install -o "$OWNER" -g "$OWNER" -m 600 .env.example .env
    sed -i "s|^ARIA2_SECRET=.*|ARIA2_SECRET=$(openssl rand -hex 24)|" .env
    sed -i "s|^APP_ADMIN_PASS=.*|APP_ADMIN_PASS=$(openssl rand -hex 8)|" .env
    echo
    echo "✔ Se creó .env con ARIA2_SECRET y APP_ADMIN_PASS aleatorios."
    echo "  Edita los datos de MySQL (DB_*) en $BASE/.env y luego ejecuta:"
    echo "    php autoschema.php && sudo bash deploy/install.sh"
    exit 0
fi
if ! grep -qE '^ARIA2_SECRET=.+' .env; then
    sed -i "s|^ARIA2_SECRET=.*|ARIA2_SECRET=$(openssl rand -hex 24)|" .env
    echo "→ ARIA2_SECRET generado"
fi

mkdir -p storage/downloads storage/aria2 storage/torrents
chown "$OWNER:www-data" storage storage/downloads storage/aria2 storage/torrents

echo "→ Generando configuración desde .env"
sudo -u "$OWNER" php deploy/render.php

DOWNLOAD_DIR="$(sudo -u "$OWNER" php -r 'require "app/bootstrap.php"; echo App\Config\Env::get("DOWNLOAD_DIR", BASE_PATH . "/storage/downloads");')"
mkdir -p "$DOWNLOAD_DIR" storage/aria2
touch storage/aria2/session.txt

echo "→ Permisos"
# .env y aria2.conf: legibles por Apache (www-data) pero no por otros usuarios
chown "$OWNER:www-data" .env storage/aria2/aria2.conf
chmod 640 .env storage/aria2/aria2.conf
# storage: escritura para www-data (aria2 y PHP) y para el dueño
chown -R "$OWNER:www-data" storage "$DOWNLOAD_DIR"
find storage "$DOWNLOAD_DIR" -type d -exec chmod 2775 {} +
find storage "$DOWNLOAD_DIR" -type f ! -name aria2.conf -exec chmod 664 {} +

echo "→ Servicio sopa-aria2"
install -m 644 deploy/generated/sopa-aria2.service /etc/systemd/system/sopa-aria2.service
systemctl daemon-reload
systemctl enable sopa-aria2
systemctl restart sopa-aria2

echo "→ Servicio sopa-worker (sincronización y avisos de Telegram)"
install -m 644 deploy/generated/sopa-worker.service /etc/systemd/system/sopa-worker.service
systemctl daemon-reload
systemctl enable sopa-worker
systemctl restart sopa-worker

echo "→ Apache"
install -m 644 deploy/generated/sopa-apache.conf /etc/apache2/conf-available/sopa.conf
a2enconf -q sopa
apache2ctl configtest
systemctl reload apache2

sleep 1
if systemctl is-active --quiet sopa-aria2; then
    echo "✔ aria2 corriendo"
else
    echo "✘ aria2 no arrancó: journalctl -u sopa-aria2 -n 50" >&2
fi
if systemctl is-active --quiet sopa-worker; then
    echo "✔ worker corriendo"
else
    echo "✘ el worker no arrancó: journalctl -u sopa-worker -n 50" >&2
fi

echo
echo "✔ Listo. Abre http://$(hostname -I | awk '{print $1}')/sopa/"

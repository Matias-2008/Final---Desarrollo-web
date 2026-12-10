#!/usr/bin/env bash
set -euo pipefail

RFID_DB_HOST="${RFID_DB_HOST:-<IP_TAILSCALE>}"
RFID_DB_NAME="${RFID_DB_NAME:-proyecto_acceso}"
RFID_DB_USER="${RFID_DB_USER:-puente}"
: "${RFID_DB_PASS:?Exporta RFID_DB_PASS con la contraseña de la base de datos}"

echo "1/5 Instalando Apache y PHP..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq apache2 php php-mysql curl ca-certificates gnupg
a2enmod rewrite >/dev/null
systemctl enable --now apache2

echo "2/5 Instalando Tailscale..."
curl -fsSL https://tailscale.com/install.sh | sh

echo "3/5 Copiando el panel..."
DIR="$(cd "$(dirname "$0")" && pwd)"
DEST=/var/www/html/rfid
mkdir -p "$DEST"
cp "$DIR/index.php" "$DIR/api_accesos.php" "$DEST/"
cat > "$DEST/config.php" <<PHP
<?php
\$host = '$RFID_DB_HOST';
\$db   = '$RFID_DB_NAME';
\$user = '$RFID_DB_USER';
\$pass = '$RFID_DB_PASS';
PHP
chown -R www-data:www-data "$DEST"
chmod 640 "$DEST/config.php"

echo "4/5 Abriendo el puerto 80..."
if command -v ufw >/dev/null 2>&1; then
  ufw allow 80/tcp >/dev/null || true
fi

echo "5/5 Reiniciando Apache..."
systemctl restart apache2

PUBLIC_IP="$(curl -s --max-time 5 ifconfig.me || true)"
echo "Listo: http://${PUBLIC_IP:-IP_PUBLICA}/rfid/index.php"
echo "Siguiente paso: sudo tailscale up y acepta el enlace de autenticación."

#!/usr/bin/env bash
# First-time folders and secrets for iSage staging.
# Never prints a secret and never overwrites one. Touches /srv/isage.org and iSage's .env only.
set -euo pipefail
B=/srv/isage.org
D=$B/deploy
mountpoint -q "$B"
mountpoint -q /var/www/isage.org
umask 077

install -d -o isage -g isage -m 700 $B/run $B/redis
[ -d $B/mysql/data ] || install -d -o 999 -g 999 -m 700 $B/mysql/data
chown root:root $B/mysql
chmod 700 $B/mysql
install -d -o root -g root -m 700 $D/secrets

for f in mysql_root mysql_isage redis; do
  [ -s "$D/secrets/$f" ] || openssl rand -hex 24 | tr -d '\n' > "$D/secrets/$f"
done
chown 999:999 $D/secrets/mysql_root $D/secrets/mysql_isage
chmod 400 $D/secrets/mysql_root $D/secrets/mysql_isage $D/secrets/redis

if [ ! -s $D/secrets/redis.conf ]; then
cat > $D/secrets/redis.conf <<CONF
bind 0.0.0.0
port 6379
requirepass $(cat $D/secrets/redis)
dir /data
appendonly yes
maxmemory 256mb
maxmemory-policy noeviction
CONF
fi
chown isage:isage $D/secrets/redis.conf
chmod 400 $D/secrets/redis.conf

printf 'ISAGE_UID=%s\nISAGE_GID=%s\n' "$(id -u isage)" "$(id -g isage)" > $D/.env

E=/var/www/isage.org/shared/.env
if [ ! -s $E ]; then
cat > $E <<CONF
APP_NAME=isage
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.isage.org
APP_KEY=base64:$(openssl rand -base64 32)
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=debug
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=isage
DB_USERNAME=isage
DB_PASSWORD=$(cat $D/secrets/mysql_isage)
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=$(cat $D/secrets/redis)
REDIS_PREFIX=isage-
CACHE_PREFIX=isage-cache-
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=redis
REDIS_QUEUE_RETRY_AFTER=180
FILESYSTEM_DISK=local
BROADCAST_CONNECTION=log
# No real email until SPF, DKIM and DMARC pass
MAIL_MAILER=log
MAIL_FROM_ADDRESS="no-reply@example.invalid"
MAIL_FROM_NAME="isage"
INERTIA_SSR_ENABLED=false
# Cloudflare's public test keys, which always pass. Staging only.
TURNSTILE_SITE_KEY=1x00000000000000000000AA
TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA
CONF
fi
chown isage:isage $E
chmod 640 $E
echo "setup ok"

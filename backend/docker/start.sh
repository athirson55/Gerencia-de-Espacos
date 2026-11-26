#!/bin/sh
set -e

cd /var/www/html

if [ -z "$APP_KEY" ]; then
  echo "ERRO: a variável APP_KEY não foi definida. Gere uma com: php artisan key:generate --show"
  exit 1
fi

# O Render informa a porta em $PORT; o Apache precisa escutar nela
PORT="${PORT:-10000}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

php artisan storage:link --force > /dev/null 2>&1 || true

# O banco (Neon) pode estar "dormindo": tenta algumas vezes antes de desistir
tries=0
until php artisan migrate --force; do
  tries=$((tries + 1))
  if [ "$tries" -ge 6 ]; then
    echo "ERRO: não foi possível migrar o banco depois de $tries tentativas."
    exit 1
  fi
  echo "Banco indisponível, nova tentativa em 5s ($tries/6)..."
  sleep 5
done

# Perfis, equipamentos e o primeiro gestor (usa ADMIN_*). Precisa rodar ANTES do config:cache.
php artisan db:seed --class=ProductionSeeder --force

php artisan config:cache

# Agendador (lembretes de reserva): roda em segundo plano enquanto o serviço estiver acordado
php artisan schedule:work &

exec apache2-foreground

#!/bin/sh
# Starts the website for local development (see "Running locally" in README.md).
set -e

if [ ! -f vendor/autoload.php ]; then
  echo "Installing PHP packages (first run only)..."
  composer install --no-interaction --prefer-dist
fi

if [ ! -f .env ]; then
  echo "Creating .env from .env.example..."
  cp .env.example .env
fi

# `artisan serve` doesn't pass most environment variables on to web requests,
# so the database settings from docker-compose.yml are written into .env.
for name in DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD; do
  value=$(printenv "$name" || true)
  [ -n "$value" ] || continue
  if grep -q "^$name=" .env; then
    sed -i "s|^$name=.*|$name=$value|" .env
  else
    echo "$name=$value" >> .env
  fi
done

if ! grep -q '^APP_KEY=base64:' .env; then
  php artisan key:generate --force
fi

echo "Waiting for the database..."
until php -r 'try { new PDO("mysql:host=" . getenv("DB_HOST") . ";dbname=" . getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Exception $e) { exit(1); }' 2>/dev/null; do
  sleep 2
done

php artisan migrate --force

echo "Website: http://localhost:8000"
exec php artisan serve --host=0.0.0.0 --port=8000

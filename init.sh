#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="$ROOT_DIR/app"

if [ ! -d "$APP_DIR" ]; then
  echo "Error: directory app/ tidak ditemukan di $ROOT_DIR" >&2
  exit 1
fi

cd "$APP_DIR"

if [ ! -d "vendor" ]; then
  if command -v composer >/dev/null 2>&1; then
    echo "Installing PHP dependencies via composer..."
    composer install --no-interaction --prefer-dist
  else
    echo "Error: vendor/ tidak ada dan composer tidak ditemukan." >&2
    exit 1
  fi
fi

if [ ! -f ".env" ] && [ -f ".env.example" ]; then
  echo "Creating .env from .env.example..."
  cp .env.example .env
  php artisan key:generate --ansi
fi

if [ ! -d "node_modules" ] && [ -f "package.json" ] && command -v npm >/dev/null 2>&1; then
  echo "Installing JS dependencies via npm..."
  npm install --no-audit --no-fund
fi

echo "Running smoke test..."
php artisan --version
php artisan test tests/Unit/ExampleTest.php

echo "init.sh OK"

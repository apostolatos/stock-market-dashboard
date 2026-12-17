# Symfony React Starter

A small stock-price lookup built with Symfony and React. Enter a company symbol, date range and email address to view daily prices in a table and chart. The application also sends a short email with the requested symbol and dates.

## Requirements

- Docker and Docker Compose
- An [Alpha Vantage API key](https://www.alphavantage.co/support/#api-key) for market data

## Local setup

Copy the environment file and set `MARKET_DATA_API_KEY` in `.env`. Use a unique `APP_SECRET` outside local development.

```sh
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose run --rm node npm ci
docker compose run --rm node npm run build
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec app php bin/console app:create-symbols
```

Open [localhost:8090](http://localhost:8090). Set `APP_PORT` to change the port, and `APP_UID` / `APP_GID` if your user ID differs from 1000.

The default `MAILER_DSN=null://null` discards email. Configure a Symfony Mailer transport and `MAIL_FROM` to deliver messages. The included database credentials are for local use only.

## How it works

The CSV in `storage/symbols.csv` supplies the list of accepted company symbols. The import command skips symbols already in the database; it does not refresh existing records.

The React form submits to Symfony, which checks the input and fetches prices from Alpha Vantage. The provider key stays on the server. Requests require a CSRF token and are limited per client IP. If the provider or mailer fails, the application reports an error.

The old `/validate` and `/send/{email}` routes have been replaced by `POST /api/quotes`; this is a breaking change for clients of the prototype. The per-IP limit is a basic safeguard, not a complete defence against distributed abuse. Configure trusted proxies and stronger protections before exposing email delivery publicly.

The application uses Alpha Vantage's compact daily series: **only the latest 100 trading days** are returned. Older or partially overlapping date ranges may therefore have missing data. The bundled symbol list is historical and can contain symbols the provider no longer supports.

## Tests

Create a separate database and run its migrations before the backend tests:

```sh
docker compose exec db mysql -uroot -plocal-root-password -e "CREATE DATABASE IF NOT EXISTS prices_test; GRANT ALL PRIVILEGES ON prices_test.* TO 'app'@'%';"
docker compose exec app php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec app vendor/bin/phpunit
docker compose exec app vendor/bin/phpstan analyse --no-progress --memory-limit=512M
docker compose run --rm node npm test
```

Tests use mocked market-data responses and do not require a live API key. Dependency checks are available with `docker compose exec app composer audit --locked` and `docker compose run --rm node npm audit`.

## Notes

The original Quandl key and previous environment configuration remain in the Git history. Revoke any old key that is still active; removing it from the current files does not remove it from earlier commits. The old database migration has been retained and updated for the current Doctrine version. Back up existing data before upgrading an installation.

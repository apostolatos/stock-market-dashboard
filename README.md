# Symfony React Starter

A small stock-price lookup built with Symfony and React. The demo displays fictional prices in a table and chart. In live mode, the application retrieves daily prices and sends an email with the requested symbol and dates.

## Requirements

- Docker and Docker Compose
- An [Alpha Vantage API key](https://www.alphavantage.co/support/#api-key) only if you use live mode

## Local setup

Copy the environment file. Demo mode is enabled by default and does not need an API key. Use a unique `APP_SECRET` outside local development.

```sh
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose run --rm node npm ci
docker compose run --rm node npm run build
```

Open [localhost:8090](http://localhost:8090). Set `APP_PORT` to change the port, and `APP_UID` / `APP_GID` if your user ID differs from 1000.

Demo mode uses fictional AAPL prices for January 2-6, 2025. The form is prefilled; it does not call an external API or send email.

For live data, set `MARKET_DATA_MODE=live` and `MARKET_DATA_API_KEY` in `.env`, then prepare the symbol database:

```sh
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec app php bin/console app:create-symbols
```

The default `MAILER_DSN=null://null` discards email. Configure a Symfony Mailer transport and `MAIL_FROM` to deliver messages in live mode. The included database credentials are for local use only. Existing installations must add `MARKET_DATA_MODE` to their `.env` file.

## How it works

The CSV in `storage/symbols.csv` supplies the list of accepted company symbols. The import command skips symbols already in the database; it does not refresh existing records.

The React form submits to Symfony, which normalizes the request into a typed DTO, validates it and fetches prices from Alpha Vantage in live mode. A response DTO defines the JSON returned to the frontend. The provider key stays on the server. Requests require a CSRF token and are limited per client IP. If the provider or mailer fails, the application reports an error.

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

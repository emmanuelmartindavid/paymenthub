# PaymentHub

Independent payment orchestration, webhook processing and financial reconciliation sandbox built with Laravel. **No real funds, card data, banking credentials or live providers.**

## Stack

PHP 8.5 (8.4 minimum), Laravel 13, MySQL 8.4, Redis 7, Docker Compose and GitHub Actions. The initial milestone validates framework boot, database migrations and Redis connectivity. The internal payment domain supports validated synthetic payment creation, idempotency, versioned transitions and atomic audit history. Synthetic provider adapters, signed webhook inbox, a durable database worker, reconciliation snapshots and an authenticated operations API/dashboard are implemented in this branch. No live processing is supported.

## Local development

Requires PHP 8.4 or 8.5, Composer and SQLite (or MySQL/Redis for integration testing).

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan test
php artisan serve
```

The health endpoint is at http://localhost:8000/up. For the local MySQL and Redis stack:

```sh
cp .env.example .env
# Generate a fresh local key and set APP_KEY in .env:
openssl rand -base64 32
# Prefix the generated value with base64:
docker compose up -d --build --wait
docker compose exec app php artisan migrate
curl http://127.0.0.1:8000/up
docker compose down
```

The Docker stack is a local development demo; only its HTTP port is published, bound to loopback. Database credentials are local-only defaults and can be overridden in .env. Never reuse them for public deployments. Do not commit .env or secrets.

## Architecture and roadmap

See [architecture and invariants](docs/architecture.md) and [design patterns and trade-offs](docs/design-patterns.md). CI tests PHP 8.4 and 8.5 on both SQLite and MySQL, and runs PHPUnit, Pint, Composer audit and real MySQL/Redis plus Docker smoke checks. See [reliability harness and evidence](docs/reliability.md) for independent-process concurrency targets. See [API contract and local demo](docs/api.md) for authentication, synthetic payment submission and worker commands. The dashboard is read-only and uses Blade with static CSS; Livewire and Tailwind are planned for a subsequent interface iteration.

This is a portfolio laboratory, not a production payment service or a copy of any employer's software.

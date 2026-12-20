# StockFlow — Inventory & Reservation API

A small CodeIgniter 4 REST API that reserves available inventory, fulfils orders and releases stock on cancellation. It demonstrates backend correctness rather than another CRUD-only project.

**Technology:** PHP 8.2+, CodeIgniter 4, MySQL-compatible MariaDB, JSON, SQL transactions.

## Run locally on Windows

1. Install PHP with intl, mbstring and mysqli, Composer, and MySQL/MariaDB. Run `composer install`.
2. Start the database service manually (e.g. XAMPP Lite) and create a **new empty** database called `stockflow`. Do not reuse a database for another project.
3. Copy the starter `env` file to `.env` and configure your actual local credentials. Generate your own token (minimum 32 characters): `php -r "echo bin2hex(random_bytes(32));"`.

```dotenv
CI_ENVIRONMENT = production
app.baseURL = 'http://127.0.0.1:8094/'
database.default.hostname = 127.0.0.1
database.default.database = stockflow
database.default.username = your_local_db_user
database.default.password = your_local_db_password
database.default.DBDriver = MySQLi
database.default.port = 3306
STOCKFLOW_TOKEN = replace_with_your_generated_token
```

4. In the project folder run `php spark migrate`, then `php spark serve --host 127.0.0.1 --port 8094`. On Windows, if MySQLi is available but disabled in the PHP CLI configuration, use `php -d extension=mysqli spark migrate` and `php -d extension=mysqli spark serve --host 127.0.0.1 --port 8094` instead. Open http://127.0.0.1:8094/ for the API reference.

All API requests use `Authorization: Bearer YOUR_TOKEN` and JSON requests use `Content-Type: application/json`. This is a single-operator local portfolio demo, not a hosted multi-tenant or production authentication system. Keep it on loopback; use HTTPS, properly scoped credentials, and rate limiting for any real deployment.

## API

[OpenAPI 3.1 contract](docs/openapi.json) can be imported into API clients without a paid service.

| Method | Endpoint | Request / behavior |
| --- | --- | --- |
| GET | /api/v1/products | First 100 products |
| POST | /api/v1/products | `{"sku":"PEN-01","name":"Blue pen","available":10}` |
| GET | /api/v1/reservations | First 100 reservations |
| POST | /api/v1/reservations | `{"reference":"ORDER-001","product_id":1,"quantity":3}` |
| POST | /api/v1/reservations/{id}/cancel | Release reserved units |
| POST | /api/v1/reservations/{id}/fulfill | Complete a reservation |

A new product or reservation returns 201; repeating the same reservation reference and payload returns 200 without another stock change. Reusing a reference with a different payload, reserving more than is available, or attempting an incompatible finalization returns 409. Invalid input returns 400/422 or 413, missing credentials 401, missing resource 404.

### Data & correctness

`products(id, sku UNIQUE, name, available)` ← `reservations(id, reference UNIQUE, product_id FK, quantity, status)`.

The reservation transaction decrements inventory using one conditional UPDATE, then inserts a unique reservation. It rolls back if either operation fails. A cancellation first changes the state from reserved to cancelled and restores the inventory in the same transaction. Fulfilment changes only state. Repeated finalization is safe.

## Integration tests

With the API running **against a fresh disposable database**, set `STOCKFLOW_TEST_TOKEN` to the local API token and run:

```powershell
$env:STOCKFLOW_TEST_URL = 'http://127.0.0.1:8094'
$env:STOCKFLOW_TEST_TOKEN = 'your_local_token'
python tests/api_smoke.py
```

Tests generate fictional unique product and order identifiers. They cover authentication, malformed requests, invalid quantities, insufficient inventory, replay, cancellation, fulfilment, and final stock levels. Never run them against a production database. No external services are required.

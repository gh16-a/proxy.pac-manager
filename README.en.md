# PAC Manager

**English** | [Русский](README.md)

A web interface for managing the `proxy.pac` file: maintaining a list of proxy
servers, domain routing rules, authorization, and generation of a ready-made
PAC file.

## About the Project

This project was created to simplify traffic routing for selected domains across multiple proxy servers. Differences in response times between proxy endpoints required splitting websites across different servers, which led to frequent manual edits to a static proxy.pac file.
Editing the configuration directly via SSH proved inconvenient, so proxy.pac-manager was developed as a lightweight tool for managing routing rules through a local web interface with automatic proxy.pac generation.
In its current form, the application's functionality is sufficient, as complex routing scenarios are not required.

## Features

- **Proxy servers** — CRUD management of the proxy list: host, port, scheme
  (`PROXY`, `HTTPS`, `SOCKS`, `SOCKS5`), enable/disable.
- **Routing rules** — domains/patterns (`*.example.com`, `googlevideo.com`)
  bound to a proxy with a priority; the `proxy.pac` file is generated from
  the rules.
- **PAC file import** — uploading a custom `proxy.pac` with parsing: proxies
  and domains are added to the existing data, duplicates are skipped.
- **Preview** — the `/pac-preview` page shows the current contents of the
  generated proxy.pac; the file itself is served via a token-protected link
  `/pac/{token}/proxy.pac`.
- **Localization** — RU/EN language switching via a URL prefix
  (`/ru/...`, `/en/...`); the link to the current page is preserved.
- **Authorization** — login with email/password, firewall-protected pages,
  CSRF tokens on forms.
- **Configurable PAC file name** — the name in the link is set by the
  `PAC_FILENAME` environment variable (e.g. `wpad.dat` for WPAD).

## Stack

| Component | Version/Implementation |
|---|---|
| PHP | 8.x (in container) |
| Framework | Symfony 7.4 |
| DB | PostgreSQL (default); MySQL/MariaDB — see the "Database" section |
| ORM | Doctrine (migrations) |
| Templates | Twig + Bootstrap 5.3 |
| Tests | PHPUnit (Unit + Functional suites) |
| Infrastructure | Docker Compose |

# Project Management via Makefile

This repository includes a self-documenting, bilingual [`Makefile`](./docs/make/README.en.md) to streamline environment bootstrapping, Docker container management, Symfony Console, Doctrine migrations, multi-DBMS backups, test suites, and custom application commands.

> **Compatibility:** Tested and verified on **macOS** (including built-in GNU Make 3.81) and **Linux** (GNU Make 4.x).

---

## Quick Start

Run `make` without arguments to display a categorized list of all available targets:

```bash
make
# or
make help
```

First-time project deployment from scratch:

```bash
make env-init   # 1. Generate .env.local from .env.local.example with random secrets & free HTTP port
make env-setup  # 2. Start containers, install dependencies, migrate DB, create admin, warm up cache & verify health
```

---

## Environment Bootstrapping & Setup

1. **`make env-init`** prepares your local configuration automatically:
   * Copies `.env.local.example` to `.env.local`.
   * Finds an available local TCP port starting from `8080` and sets `HTTP_PORT`.
   * Generates cryptographically secure random values for `APP_SECRET`, `PAC_URL_SECRET` (`CHANGE_ME_PAC_TOKEN`), `ADMIN_PASSWORD`, and `DB_PASSWORD` / `POSTGRES_PASSWORD`.
   * **Backup & DB Password Protection:** If `.env.local` already exists, prompts for confirmation `[y/N]`, saves a backup copy to `.env.local.bak`, and asks whether to preserve the existing database password `[Y/n]` so existing PostgreSQL volumes remain compatible.
2. **`make env-setup`** runs the full initial setup pipeline in one command (`up` → `install` → `migrate` → `admin-init` → `health` → `cache:warmup`) and prints the administrator credentials upon completion. If `.env.local` is missing, it offers to run `make env-init` interactively.

---

## Database Backups & Rotation

The `Makefile` supports compressed `.sql.gz` backups for **PostgreSQL**, **MySQL**, and **SQLite** (controlled via `DB_TYPE`):

* **`make db-backup`** — creates a timestamped compressed dump in `var/backups/` and automatically rotates old files (deletes backups older than `BACKUP_KEEP_DAYS`, while always preserving at least `BACKUP_MIN_KEEP` latest copies).
* **`make db-backups`** — lists all available backups for the current `DB_TYPE` (newest first) with file sizes and timestamps.
* **`make db-restore`** — restores the database from a backup (protected by `guard-not-prod` and `[y/N]` confirmation):
  ```bash
  make db-restore                                       # Restores from the latest backup automatically
  make db-restore var/backups/postgres_20261203.sql.gz  # Restores from a specific file (positional)
  make db-restore FILE=var/backups/postgres_20261203.sql.gz
  ```

---

## Passing Arguments to Targets

Targets `sf`, `logs`, `tests`, `composer`, `app-admin-create`, `app-pac-generate`, and `db-restore` support two ways of passing arguments:

### 1. Positional Arguments (without `ARGS=`)
Works for commands and arguments that **do not start with a hyphen `-`**:

```bash
make sf debug:router
make sf make:entity
make logs nginx
make tests UserTest
make composer require symfony/mailer
```

### 2. Using the `ARGS` Variable (for flags with `-` and `--`)
Because GNU Make intercepts arguments starting with `-` as its own CLI options, any flags like `--testdox`, `--filter`, or `--help` must be passed via `ARGS="..."`:

```bash
make tests ARGS="--testdox --filter UserTest"
make cc ARGS="--env=prod"
make app-admin-create ARGS="--help"
make app-pac-generate ARGS="--output=public/proxy.pac"
```

> **Note:** Running `make app-pac-generate` without arguments defaults to `--dry-run`.

---

## Configuration & Environment Overrides

The `Makefile` automatically loads variables from `.env` and `.env.local` (values in `.env.local` take precedence). You can override any default setting in `.env.local`:

| Variable | Default | Description |
| :--- | :--- | :--- |
| `APP_ENV` | `dev` | Application environment (`dev`, `test`, `prod`). |
| `DC` | `docker compose` | Docker Compose command (quotes are stripped automatically if used). |
| `PHP_CONTAINER` | `php` | Name of the PHP service in `docker-compose.yml`. |
| `WEB_CONTAINER` | `nginx` | Name of the web server service in `docker-compose.yml`. |
| `DB_CONTAINER` | `db` | Name of the database service in `docker-compose.yml`. |
| `HTTP_PORT` | `8080` | Host port mapped to Nginx. |
| `DB_TYPE` | `postgres` | Database engine for backup/restore (`postgres`, `mysql`, `sqlite`). |
| `BACKUP_DIR` | `var/backups` | Directory for storing database backups. |
| `BACKUP_KEEP_DAYS` | `10` | Delete backups older than this number of days. |
| `BACKUP_MIN_KEEP` | `3` | Minimum number of latest backups to keep regardless of age. |
| `POSTGRES_DATA_DIR` | *empty* | Optional host path for bind-mounted PostgreSQL data (wiped by `make down-volumes`). |
| `TESTS_DB_RECREATE` | `0` | Set to `1` to automatically drop & recreate the test database before `make tests`. |
| `MAKE_LANG` | *auto* | Language for help output and prompts (`en` or `ru`). Auto-detected from system `LANG`. |

### Inspecting Resolved Variables
To check the exact value resolved by `make` (including `.env.local` overrides), run:

```bash
make print-local-APP_ENV
make print-local-DC
```

---

## Localization (`en` / `ru`)

All help descriptions and terminal prompts are stored in `.make/`:
* `.make/lang.en.mk` — English localization;
* `.make/lang.ru.mk` — Russian localization.

You can force a specific language in `.env.local` (`MAKE_LANG=en`) or per invocation:

```bash
make help MAKE_LANG=en
```

---

## Safety Guards & Health Checks

* **Production Guards (`guard-not-prod`):** Destructive targets (`diff`, `fixtures`, `db-reset`, `db-restore`, `down-volumes`) check `APP_ENV` both in host `.env` files and inside the running PHP container. Execution aborts immediately if `APP_ENV=prod` is detected. `db-reset`, `db-restore`, and `down-volumes` also require interactive confirmation `[y/N]`.
* **Container State Guards (`guard-running` / `guard-not-running`):** Prevents running console/backup commands when containers are stopped, or running `env-setup` when containers are already active.
* **Public Port Warning (`check-public-port`):** Automatically runs during `make up`, `make build`, and `make health` to warn if Nginx is bound to all network interfaces (`0.0.0.0` / `[::]`) and exposed externally.

---

## Available Targets

### Setup & Initialization
* `make env-init` — Generate `.env.local` from `.env.local.example` (with backup & random secrets).
* `make env-setup` — Full initial setup: start containers, install dependencies, migrate DB, create admin, check health, and warm up cache.

### Application Commands
* `make app-admin-create` — Create a `ROLE_ADMIN` user or update an existing user's password.
* `make app-pac-generate` — Generate `proxy.pac` from current rules (defaults to `--dry-run`).

### Docker Management & State
* `make up` / `make down` / `make restart` — Start, stop, and restart containers (using `--env-file .env.local`).
* `make build` — Rebuild Docker images and start containers.
* `make deploy` - Pull code, rebuild images with APP_VERSION and restart containers, runs database migrations.
* `make update-images` — Update Docker images to rebuild images and start containers.
* `make down-volumes` — Stop containers, remove Docker volumes, and wipe `POSTGRES_DATA_DIR` (if configured).
* `make health` — Check container status, public port binding, and HTTP response.
* `make ps` — List running containers.
* `make logs` — Follow container logs.
* `make shell` — Open an interactive `sh` session inside the PHP container.
* `make php` — Run PHP inside the PHP container.

### Symfony & Database
* `make sf` — Run any `bin/console` command.
* `make cc` — Clear Symfony cache.
* `make composer` / `make install` — Run Composer commands or install dependencies.
* `make migrate` / `make diff` / `make status` — Manage Doctrine migrations.
* `make fixtures` — Load Doctrine fixtures.
* `make db-reset` — Drop and recreate the database, run migrations, and load fixtures.

### Database Backups
* `make db-backup` — Create a compressed `.sql.gz` dump and rotate old backups.
* `make db-backups` — List available backup files with size and timestamp.
* `make db-restore` — Restore database from the latest or specified backup file.

### Tests & Code Quality
* `make ti` — Run PHPUnit tests in an interactive loop.
* `make tests` — Run PHPUnit (recreates the test DB beforehand if `TESTS_DB_RECREATE=1`).
* `make tests-dox` — Run PHPUnit with `--testdox` output.
* `make stan` — Run PHPStan static analysis.
* `make cs-fix` — Format code with PHP-CS-Fixer.

## Localization

The language is defined by the URL prefix: `/ru/...` or `/en/...`.

```yaml
# config/routes.yaml
root_redirect:
    path: /
    controller: Symfony\Bundle\FrameworkBundle\Controller\RedirectController::redirectAction
    defaults:
        route: app_login
        _locale: ru
        permanent: false

controllers:
    resource: ../src/Controller/
    type: attribute
    prefix: '/{_locale}'
    requirements:
        _locale: 'ru|en'
    defaults:
        _locale: ru
```

The default `_locale: ru` in the `controllers` block is needed both for
matching URLs without a prefix and for generating links without an explicit
locale — including in functional tests and console commands.

The language switcher in `base.html.twig` preserves the current route and its
parameters (including record IDs):

```twig
{% set current_route = app.request.attributes.get('_route') %}
{% set route_params = app.request.attributes.get('_route_params')|default({}) %}

<a class="nav-link {{ app.request.locale == 'ru' ? 'active' }}"
   href="{{ current_route ? path(current_route, route_params|merge({_locale: 'ru'})) : path('app_proxy_index', {_locale: 'ru'}) }}">RU</a>
<a class="nav-link {{ app.request.locale == 'en' ? 'active' }}"
   href="{{ current_route ? path(current_route, route_params|merge({_locale: 'en'})) : path('app_proxy_index', {_locale: 'en'}) }}">EN</a>
```

Translation files — `translations/messages.ru.yaml` and
`translations/messages.en.yaml`; to list missing and unused keys:
`php bin/console debug:translation en --domain=messages`.

## Project structure

```
src/
  Controller/        PacRuleController, ProxyServerController, PacController, etc.
  Entity/            ProxyServer (host, port, scheme), PacRule (pattern, priority);
                     both entities store createdAt and updatedAt
  Form/              ProxyServerType, PacRuleType, PacImportType
  Service/           PacFileParser, PacImporter, PacGenerator
templates/
  pac/import.html.twig   the import page
  proxy/                 proxy list and editing
translations/            messages.ru.yaml, messages.en.yaml
tests/
  Functional/            RuleEditTest, ProxyEditTest, PacImportTest, PacControllerTest
  Unit/                  PacFileParserTest, PacGeneratorTest
migrations/
```

## Main routes

| Name | Method | Path |
|---|---|---|
| `root_redirect` | ANY | `/` |
| `app_health` | ANY | `/{_locale}/api/health` |
| `app_pac` | ANY | `/{_locale}/pac/{token}/proxy.pac` |
| `app_pac_preview` | ANY | `/{_locale}/pac-preview` |
| `app_pac_import` | GET/POST | `/{_locale}/pac/import` |
| `app_rule_index` | ANY | `/{_locale}/rules` |
| `app_rule_edit` | ANY | `/{_locale}/rules/{id}/edit` |
| `app_rule_delete` | POST | `/{_locale}/rules/{id}/delete` |
| `app_proxy_index` | ANY | `/{_locale}/proxies` |
| `app_proxy_edit` | ANY | `/{_locale}/proxies/{id}/edit` |
| `app_proxy_delete` | POST | `/{_locale}/proxies/{id}/delete` |
| `app_proxy_toggle` | POST | `/{_locale}/proxies/{id}/toggle` |
| `app_login` | ANY | `/{_locale}/login` |
| `app_logout` | ANY | `/{_locale}/logout` |

To get the list of current routes, run `make sf debug:router`.

## PAC import

The `POST /pac/import` page accepts a file (up to 512 KB).

The parser understands the typical PAC file structure:

```js
if (dnsDomainIs(host, ".example.com") || shExpMatch(url, "*.foo.com/*")) {
    return "SOCKS5 192.168.0.15:21080";
}
if (isInNet(host, "192.168.0.0","255.255.255.0") || host == "192.168.15.15") {
    return "SOCKS5 192.168.0.15:31080";
}
```

What it recognizes:

- `dnsDomainIs(host, "...")` and `shExpMatch(url, "...")` functions;
- `isInNet(host, "...", "...")` and `host == "..." ` checks;
- the return values `PROXY`, `HTTP`, `HTTPS`, `SOCKS4`, `SOCKS5` (a space after the
  keyword may be missing — `return"PROXY ..."` is also accepted);
- block comments `/* ... */` and single-line `//` comments are ignored
  (the `//` is cut only at a line boundary or after `;`/`}`, so that
  patterns containing slashes are not damaged);
- `return "DIRECT"` is not imported (a direct connection has no proxy).
- `isPlainHostName(host)` and `host / !host` checks are ignored

Insertion rules:

- proxies are unique by the `scheme + host + port` triple — no duplicates
  are created;
- a rule is skipped if such a "pattern + proxy" pair already exists;
- priorities of new rules continue after the maximum existing one.

**Parser limitations** (deliberate): variables, loops and extracted domain
arrays are not expanded; nested `if` statements and code before `return`
cause the rule to be skipped (safer than binding it to the wrong proxy);
chains like `return "PROXY a; SOCKS5 b"` are taken by the first scheme.
For non-standard files, the upload ends with a clear validation error
instead of corrupting the data.

Note: all controller routes carry the locale prefix, so the real form path is
`/ru/pac/import` (or `/en/pac/import`). In templates, always generate the
path via `path('app_pac_import')` — Symfony inserts the locale itself; a
hard-coded `action="/pac/import"` will not work.

## Command-line usage

PAC generation does not require the web interface — everything is available
via the Symfony Console.

Show the generated PAC in the terminal (without writing to disk):

```bash
docker compose exec php php bin/console app:pac:generate --dry-run
```

Write to a file. The default path is `<project>/var/pac/<PAC_FILENAME>`:
the file name comes from the `PAC_FILENAME` environment variable (see the
"Serving proxy.pac" and "Environment variables" sections):

```bash
# default name: var/pac/proxy.pac (or var/pac/wpad.dat when PAC_FILENAME=wpad.dat)
docker compose exec php php bin/console app:pac:generate

# explicit path via --output (overrides the default)
docker compose exec php php bin/console app:pac:generate --output=/var/www/var/pac/proxy.pac

# positional argument — same as --output, with lower priority
docker compose exec php php bin/console app:pac:generate /tmp/proxy.pac
```

Show the version:

```bash
docker compose exec php php bin/console app:pac:generate --about
```

The message language of the commands is switched with the `--locale` option;
by default it is taken from `DEFAULT_LOCALE`:

```bash
docker compose exec php php bin/console app:pac:generate --locale=en --dry-run
```

Creating an administrator (or updating the password of an existing one) is
the `app:create-admin` command; validation error messages (invalid email,
short password) are localized as well:

```bash
docker compose exec php php bin/console app:create-admin admin@example.com 'password'

# English output
docker compose exec php php bin/console app:create-admin admin@example.com 'password' --locale=en
```

Typical scenarios:

- **checking after editing the rules** — use `--dry-run` and eyeball which
  `return` lines made it into the file without touching the production one;
- **exporting a copy** — `--output` writes wherever you point it (for a
  backup or to hand the file to an external web server serving static
  content);
- **cron** — the command returns exit code 0 on success, so it is suitable
  for a scheduler: generate on a schedule if the database changes rarely and
  the file is fetched by an external script.

Changes to rules or proxies (including a PAC file import) are immediately
reflected at `/{en,ru}/pac/{token}/{PAC_FILENAME}` — the command is only needed
for file output and verification.

## Serving proxy.pac: token link and web download

The PAC file is served at a permanent link of the form:

    /{en,ru}/pac/{token}/proxy.pac

The current link can be copied right in the control panel — the `PAC-FILE`
item in the top menu.

### How the protection works

The token is a secret value (configured via an environment variable); it is
the same for all clients and does not change when the rules are edited.
Protection is needed because the browser does not send session cookies when
fetching the PAC file, and a redirect to the login page would turn the PAC
into HTML and break the proxy.

- The token is compared with `hash_equals()` — timing-attack protection.
- An invalid token yields an honest `403` without a redirect: for a PAC
  file this is better than a login page.

### Configurable file name

The file name in the link is set by the `PAC_FILENAME` environment variable
(`proxy.pac` by default). The route accepts `{filename}` and compares it
with the configuration: a mismatch yields an honest `404` — the same way an
invalid token does.

The use case for this setting is WPAD: in that scheme clients request the
file under a fixed name, `wpad.dat`. Renaming works like a token rotation:
the old link immediately starts returning `404`, so after changing
`PAC_FILENAME` the new link must be distributed to all clients again.

## Authorization and root redirect

The root `/` redirects to the login page in the current locale by route name
(`app_login`) — see `root_redirect` in `config/routes.yaml`.

All controller routes live under the `/{_locale}` prefix, so the patterns in
`access_control` and the login paths must take the prefix into account —
otherwise you will get a redirect loop:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/(_(profiler|wdt)|assets)/, roles: PUBLIC_ACCESS }
        - { path: ^/$, roles: PUBLIC_ACCESS }
        - { path: ^/(ru|en)/login, roles: PUBLIC_ACCESS }
        - { path: ^/, roles: ROLE_USER }

    firewalls:
        main:
            lazy: true
            form_login:
                login_path: app_login   # route name, not '/login'
                check_path: app_login   # route name, not '/login'
                enable_csrf: true
            logout:
                path: app_logout
```

The `access_control` rules are checked top-down — exceptions must come
before the `path: ^/` rule.

## Security: CSRF protection of forms

The editing forms (proxies, rules, import) are protected with CSRF tokens in
stateless mode (Symfony 7.2+). Unlike the classic scheme, the token is not
stored in the session: validation is based on two criteria —

1. the request must come from the same Origin/Referer as the application
   itself;
2. if the `csrf-token` cookie is present, its value must match the value of
   the `_token` field (double-submit cookie).

The `_token` value itself is not a secret — forgery is prevented by the
Origin check and the cookie comparison. Behind a reverse proxy,
trusted_proxies (X-Forwarded-*) must be configured correctly, otherwise
legitimate requests will be rejected with 422.

Consequence for functional tests: BrowserKit does not execute JavaScript, so
the cookie is never generated and the `_token` field is not involved in
validation. A CSRF-rejection test must be built by spoofing the Origin
(`HTTP_ORIGIN => 'https://evil.example'`) rather than by corrupting the
token — the expected response code in that case is 422.

## Client updates of the PAC file

The link is stable: the path does not change with each edit of the list, so
"informing clients about the new path" is not required — such a channel does
not exist in the PAC protocol anyway. File freshness is provided by HTTP
headers:

- `ETag` — a SHA-256 of the generated PAC contents. The client sends
  `If-None-Match`, and the server responds with `304 Not Modified` if the
  file has not changed: the revalidation stays cheap even with
  `Cache-Control: no-cache`.
- `Last-Modified` — the date of the last rule change (from `updatedAt`),
  for clients relying on `If-Modified-Since`.

The `updatedAt` fields of the `ProxyServer` and `PacRule` entities are the
basis for computing `Last-Modified` and conditional `304` responses; without
them, server-side caching will not work.

A limitation of PAC itself (it cannot be worked around): the browser applies
the new contents **after a restart or a network change**. That is fine —
frequent rule edits do not require frequent client reconfiguration.

### Client setup

- **manually** — copy the tokenized link and enter it in the browser proxy
  settings or system settings ("Automatic proxy configuration URL" /
  Auto-config URL). Once: the URL does not change when the rules are edited.
- **via WPAD** — if WPAD is configured in your network, the proxy.pac link
  must be served from it, and browsers will pick the file up automatically.
  PAC Manager itself does not run a WPAD server — that is the job of the
  external infrastructure.

### Token rotation

If the link is compromised, it is enough to change the environment variable
holding the token and send the new link to the clients — no code or route
changes are required.

### Verification

Preview with syntax highlighting — `/pac-preview` (requires authorization).
To check "what the browser actually receives":

```bash
curl -s http://localhost:8080/{en,ru}/pac/{token}/proxy.pac | head -20
```

The response must match the output of `app:pac:generate --dry-run`. On a
repeat request with the `If-None-Match` header, a `304 Not Modified` must be
returned.

## Tests

```bash
# the whole suite
docker compose exec php ./vendor/bin/phpunit --testdox

# a separate suite
docker compose exec php ./vendor/bin/phpunit tests/Functional/RuleEditTest.php --testdox
docker compose exec php ./vendor/bin/phpunit tests/Unit/PacFileParserTest.php --testdox
```

Functional tests run in an isolated environment (`--env=test`); migrations
for the test DB are applied separately from production.

Nuances related to localized routes:

- the controller's `generateUrl()` is not available in a test class — take
  the URL from the router service:

  ```php
  $url = static::getContainer()->get('router')->generate('app_pac_import');
  ```

  With the `_locale: ru` default present in `routes.yaml`, no extra
  parameters are needed; otherwise pass `['_locale' => 'ru']` explicitly.
- the CSRF check in tests is done by spoofing the Origin (see "Security:
  CSRF protection of forms"), not by corrupting the token.

## Database: PostgreSQL and MySQL

By default, the project runs on PostgreSQL — migrations and tests are written
with it in mind. Switching to MySQL/MariaDB is done through configuration
only:

```yaml
# docker-compose.yml
db:
    image: mysql:8.4
    environment:
        MYSQL_DATABASE: pac
        MYSQL_USER: pac
        MYSQL_PASSWORD: secret
        MYSQL_ROOT_PASSWORD: secret
    volumes:
        - db_data:/var/lib/mysql
    healthcheck:
        test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
```

```env
# .env.local
DATABASE_URL="mysql://pac:secret@db:3306/pac?serverVersion=8.4&charset=utf8mb4"
```

Three things without which nothing will work:

- the `mysql://` scheme — Doctrine selects the PDO driver based on it;
- `serverVersion=8.4` — without it Doctrine tries to query the DB version at
  container compile time and fails if the database is not up yet;
- `charset=utf8mb4` — Doctrine's default MySQL scheme sometimes falls back
  to 3-byte `utf8`, and part of the Unicode range (emoji) is not stored.

No entrypoint changes are needed: its database wait checks the TCP port from
`DATABASE_URL` and works identically for both engines.

Migration nuances:

- `jsonb` does not exist in MySQL — use `json`;
- `uuid` becomes `CHAR(36)` by default;
- on Linux, MySQL is case-sensitive for table names by default — if the
  project has raw SQL queries, review them;
- migrate the schema to an empty database with migrations, not a dump.

## Environment variables

All possible variables are documented in the .env.local.example template file. During installation via make, this file is copied to .env.local, automatically generating random values for sensitive data (such as passwords, secrets, etc.).

```bash
make env-init
make env-setop
```

## Useful commands

```bash
docker compose exec php php bin/console cache:clear
docker compose exec php php bin/console doctrine:migrations:diff
docker compose exec php php bin/console doctrine:migrations:migrate

# inspect table contents
docker compose exec php php bin/console dbal:run-sql "SELECT id, name, host, port, scheme FROM proxy_server"
```

## License

The project is distributed under the MIT license (the [`LICENSE`](LICENSE) file). In the
copyright holder line, a nickname or an organization name may be used —
providing a real surname is not required.

## Contributing

1. Fork the repository.
2. Make your changes and write tests for the new functionality.
3. Submit a Pull Request with a description of the changes and the test
   results.

## Version

The version is set by the `APP_VERSION` environment variable and is available:

- in the web interface footer;
- at the `/api/health` endpoint (JSON);
- via CLI: `docker compose exec php php bin/console app:pac:generate --about`.

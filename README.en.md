# PAC Manager

A web interface for managing the `proxy.pac` file: maintaining a list of proxy
servers, domain routing rules, authorization, and generation of a ready-made
PAC file.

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

## Quick start

```bash
# start the environment
docker compose up -d

# install dependencies (first run)
docker compose exec php composer install

# apply migrations
docker compose exec php php bin/console doctrine:migrations:migrate

# open the application
# http://localhost:8080
```

The port is taken from `docker-compose.yml` — adjust it if necessary.

When you open the root `/`, you are redirected to the login page
(`/ru/login`) — see the "Authorization and root redirect" section.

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

## PAC import

The `POST /pac/import` page accepts a file (up to 512 KB) and parses it with
the `App\Service\PacFileParser` service.

The parser understands the typical PAC file structure:

```js
if (dnsDomainIs(host, ".example.com") || shExpMatch(url, "*.foo.com/*")) {
    return "SOCKS5 192.168.0.15:21080";
}
```

What it recognizes:

- the conditions `dnsDomainIs(host, "...")` and `shExpMatch(url, "...")`;
- the return values `PROXY`, `HTTPS`, `SOCKS`, `SOCKS5` (a space after the
  keyword may be missing — `return"PROXY ..."` is also accepted);
- block comments `/* ... */` and single-line `//` comments are ignored
  (the `//` is cut only at a line boundary or after `;`/`}`, so that
  patterns containing slashes are not damaged);
- `return "DIRECT"` is not imported (a direct connection has no proxy).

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

An example `.env.local` (not committed to the repository; real values are
for production only):

```env
DATABASE_URL="postgresql://db_user:db_password@db:5432/proxy_db?serverVersion=15"
APP_SECRET="change_this_to_a_random_secret"
PAC_TOKEN="long-random-token-for-pac-url"
PAC_FILENAME="proxy.pac"
APP_VERSION="1.0.1"
DEFAULT_LOCALE="ru"
```

Dummy values are fine for development — real ones are injected at deploy
time from the server's environment variables.

## Useful commands

```bash
docker compose exec php php bin/console cache:clear
docker compose exec php php bin/console doctrine:migrations:diff
docker compose exec php php bin/console doctrine:migrations:migrate

# inspect table contents
docker compose exec php php bin/console dbal:run-sql "SELECT id, name, host, port, scheme FROM proxy_server"
```

## License

The project is distributed under the MIT license (the `LICENSE` file). In the
copyright holder line, a nickname or an organization name may be used —
providing a real surname is not required.

## Contributing

1. Fork the repository.
2. Make your changes and write tests for the new functionality.
3. Submit a Pull Request with a description of the changes and the test
   results.

## Version

Current version: `v1.0.1`
The version is set by the `APP_VERSION` environment variable and is available:

- in the web interface footer;
- at the `/api/health` endpoint (JSON);
- via CLI: `docker compose exec php php bin/console app:pac:generate --about`.

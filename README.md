# PAC Manager

Веб-интерфейс для управления файлом `proxy.pac`: ведение списка прокси-серверов,
правил маршрутизации доменов, авторизация и генерация готового PAC-файла.

## Возможности

- **Прокси-серверы** — CRUD-управление списком прокси: хост, порт, схема
  (`PROXY`, `HTTPS`, `SOCKS`, `SOCKS5`), вкл/выкл.
- **Правила маршрутизации** — домены/шаблоны (`*.example.com`, `googlevideo.com`)
  с привязкой к прокси и приоритетом; генерация `proxy.pac` из правил.
- **Импорт PAC-файла** — загрузка пользовательского `proxy.pac` с разбором:
  прокси и домены добавляются к существующим данным, дубликаты пропускаются.
- **Предпросмотр** — страница `/pac-preview` показывает текущее содержимое
  сгенерированного proxy.pac; файл раздаётся по защищённой токеном ссылке
  `/pac/{token}/proxy.pac`.
- **Локализация** — переключение языка RU/EN через префикс в URL
  (`/ru/...`, `/en/...`), ссылка на текущую страницу сохраняется.
- **Авторизация** — вход по email/паролю, страницы под защитой firewall'а,
  CSRF-токены на формах.
- **Настраиваемое имя PAC-файла** — имя в ссылке задаётся переменной
  окружения `PAC_FILENAME` (например, `wpad.dat` для WPAD).

## Стек

| Компонент | Версия/реализация |
|---|---|
| PHP | 8.x (в контейнере) |
| Фреймворк | Symfony 7.4 |
| БД | PostgreSQL (по умолчанию); MySQL/MariaDB — см. раздел «База данных» |
| ORM | Doctrine (миграции) |
| Шаблоны | Twig + Bootstrap 5.3 |
| Тесты | PHPUnit (Unit + Functional suites) |
| Инфраструктура | Docker Compose |

## Быстрый старт

```bash
# запустить окружение
docker compose up -d

# установить зависимости (первый запуск)
docker compose exec php composer install

# применить миграции
docker compose exec php php bin/console doctrine:migrations:migrate

# открыть приложение
# http://localhost:8080
```

Порт берётся из `docker-compose.yml` — при необходимости поправьте под себя.

При открытии корня `/` выполняется редирект на страницу входа (`/ru/login`),
см. раздел «Авторизация и корневой редирект».

## Локализация

Язык задаётся префиксом в URL: `/ru/...` или `/en/...`.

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

Дефолт `_locale: ru` в блоке `controllers` нужен и для матчинга URL без
префикса, и для генерации ссылок без явного указания локали — в том числе
в функциональных тестах и консольных командах.

Переключатель языка в `base.html.twig` сохраняет текущий маршрут и параметры
(включая ID записей):

```twig
{% set current_route = app.request.attributes.get('_route') %}
{% set route_params = app.request.attributes.get('_route_params')|default({}) %}

<a class="nav-link {{ app.request.locale == 'ru' ? 'active' }}"
   href="{{ current_route ? path(current_route, route_params|merge({_locale: 'ru'})) : path('app_proxy_index', {_locale: 'ru'}) }}">RU</a>
<a class="nav-link {{ app.request.locale == 'en' ? 'active' }}"
   href="{{ current_route ? path(current_route, route_params|merge({_locale: 'en'})) : path('app_proxy_index', {_locale: 'en'}) }}">EN</a>
```

Файлы переводов — `translations/messages.ru.yaml` и `translations/messages.en.yaml`;
просмотр отсутствующих и неиспользуемых ключей:
`php bin/console debug:translation en --domain=messages`.

## Структура проекта

```
src/
  Controller/        PacRuleController, ProxyServerController, PacController и др.
  Entity/            ProxyServer (host, port, scheme), PacRule (pattern, priority);
                     обе сущности хранят createdAt и updatedAt
  Form/              ProxyServerType, PacRuleType, PacImportType
  Service/           PacFileParser, PacImporter, PacGenerator
templates/
  pac/import.html.twig   страница импорта
  proxy/                 список и редактирование прокси
translations/            messages.ru.yaml, messages.en.yaml
tests/
  Functional/            RuleEditTest, ProxyEditTest, PacImportTest, PacControllerTest
  Unit/                  PacFileParserTest, PacGeneratorTest
migrations/
```

## Основные маршруты

| Имя | Метод | Путь |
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

## Импорт proxy.pac

Страница `POST /pac/import` принимает файл (до 512 КБ) и разбирает его
сервисом `App\Service\PacFileParser`.

Парсер понимает типовую структуру PAC-файлов:

```js
if (dnsDomainIs(host, ".example.com") || shExpMatch(url, "*.foo.com/*")) {
    return "SOCKS5 192.168.0.15:21080";
}
```

Что распознаётся:

- условия `dnsDomainIs(host, "...")` и `shExpMatch(url, "...")`;
- значения возврата `PROXY`, `HTTPS`, `SOCKS`, `SOCKS5` (пробел после ключевого
  слова может отсутствовать, допустим и `return"PROXY ..."`);
- закомментированные блоки `/* ... */` и однострочные `//` игнорируются
  (резка `//` выполняется только на границе строки или после `;`/`}`, чтобы
  не портить домены со слэшами в шаблонах);
- `return "DIRECT"` не импортируется (прямое соединение не имеет прокси).

Правила вставки:

- прокси уникальны по тройке `scheme + host + port` — дубликаты не создаются;
- правило пропускается, если такая пара «паттерн + прокси» уже есть;
- приоритеты новых правил продолжаются после максимального существующего.

**Ограничения парсера** (осознанные): переменные, циклы и вынесенные массивы
доменов не разворачиваются; вложенные `if` и код перед `return` приводят к
пропуску правила (безопаснее, чем неверная привязка к чужому прокси);
цепочки вида `return "PROXY a; SOCKS5 b"` берутся по первой схеме.
Для нестандартных файлов загрузка завершится понятной ошибкой валидации,
а не порчей данных.

Примечание: у всех маршрутов контроллеров есть префикс локали, поэтому
реальный путь формы — `/ru/pac/import` (или `/en/pac/import`). В шаблонах
путь всегда генерируйте через `path('app_pac_import')` — Symfony подставит
локаль сам; жёстко прописанный `action="/pac/import"` работать не будет.

## Работа из командной строки

Генерация proxy.pac не требует веб-интерфейса — всё доступно через
Symfony Console.

Показать сгенерированный PAC в терминале (без записи на диск):

```bash
docker compose exec php php bin/console app:pac:generate --dry-run
```

Записать в файл. По умолчанию путь — `<проект>/var/pac/<PAC_FILENAME>`:
имя файла берётся из переменной окружения `PAC_FILENAME` (см. разделы
«Раздача proxy.pac» и «Переменные окружения»):

```bash
# дефолтное имя: var/pac/proxy.pac (при PAC_FILENAME=wpad.dat — var/pac/wpad.dat)
docker compose exec php php bin/console app:pac:generate

# явный путь через --output (побеждает дефолт)
docker compose exec php php bin/console app:pac:generate --output=/var/www/var/pac/proxy.pac

# позиционный аргумент — то же, что --output, с более низким приоритетом
docker compose exec php php bin/console app:pac:generate /tmp/proxy.pac
```

Показать версию:

```bash
docker compose exec php php bin/console app:pac:generate --about
```

Язык сообщений команд переключается опцией `--locale`; по умолчанию он берётся
из `DEFAULT_LOCALE`:

```bash
docker compose exec php php bin/console app:pac:generate --locale=en --dry-run
```

Создание администратора (или обновление пароля существующего) — команда
`app:create-admin`; сообщения об ошибках валидации (некорректный email,
короткий пароль) тоже локализованы:

```bash
docker compose exec php php bin/console app:create-admin admin@example.com 'пароль'

# английский вывод сообщений
docker compose exec php php bin/console app:create-admin admin@example.com 'пароль' --locale=en
```

Типовые сценарии:

- **проверка после правки правил** — `--dry-run` и глазами смотрим, какие
  `return` попали в файл, не затрагивая боевой;
- **выгрузка копии** — `--output` пишет туда, куда укажете (например, для
  бэкапа или передачи на внешний веб-сервер, отдающий статику);
- **cron** — команда возвращает код 0 при успехе, поэтому пригодна для
  планировщика: генерация по расписанию, если база меняется редко, а файл
  забирается внешним скриптом.

Изменения в правилах или прокси (включая импорт PAC-файла) сразу отражаются
на выдаче `/{en,ru}/pac/{token}/{PAC_FILENAME}` — команда нужна только для
файлового вывода и контроля.

## Раздача proxy.pac: токен-ссылка и загрузка с веб

PAC-файл отдаётся по постоянной ссылке вида:

    /{en,ru}/pac/{token}/proxy.pac

Актуальную ссылку можно скопировать прямо в панели управления —
в верхнем меню `PAC-FILE`.

### Как устроена защита

Токен — секретное значение (конфигурируется переменной окружения), оно
одинаково для всех клиентов и не меняется при редактировании правил.
Защита нужна потому, что браузер не шлёт cookie сессии за PAC-файлом,
а редирект на страницу логина превратил бы PAC в HTML и сломал прокси.

- Сравнение токена выполняется через `hash_equals()` — защита от
  timing-атак.
- Неверный токен даёт честный `403` без редиректа: для PAC это лучше,
  чем страница логина.

### Настраиваемое имя файла

Имя файла в ссылке задаётся переменной окружения `PAC_FILENAME`
(по умолчанию `proxy.pac`). Маршрут принимает `{filename}` и сверяет его
с конфигурацией: несовпадение даёт честный `404` — так же, как неверный
токен.

Сценарий для этой настройки — WPAD: в этой схеме клиенты запрашивают файл
с фиксированным именем `wpad.dat`. Смена имени работает как ротация
токена: старая ссылка сразу отдаёт `404`, поэтому после смены `PAC_FILENAME`
новую ссылку нужно раздать всем клиентам заново.

## Авторизация и корневой редирект

Корень `/` перенаправляет на страницу входа в текущей локали по имени
маршрута (`app_login`) — см. `root_redirect` в `config/routes.yaml`.

Все маршруты контроллеров живут под префиксом `/{_locale}`, поэтому паттерны
в `access_control` и пути логина должны учитывать префикс — иначе
получится редирект-петля:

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
                login_path: app_login   # имя маршрута, а не '/login'
                check_path: app_login   # имя маршрута, а не '/login'
                enable_csrf: true
            logout:
                path: app_logout
```

Правила в `access_control` проверяются сверху вниз — исключения должны
идти до правила `path: ^/`.

## Безопасность: CSRF-защита форм

Формы редактирования (прокси, правила, импорт) защищены CSRF-токенами
в stateless-режиме (Symfony 7.2+). В отличие от классической схемы,
токен не хранится в сессии: валидация выполняется по двум критериям —

1. запрос должен идти с того же Origin/Referer, что и само приложение;
2. при наличии cookie `csrf-token` её значение обязано совпадать со
   значением поля `_token` (double-submit cookie).

Само значение `_token` секретом не является — подделка отсекается
проверкой Origin и сравнением cookie. За reverse proxy требуется
корректная настройка trusted_proxies (X-Forwarded-*), иначе легитимные
запросы будут отклоняться с 422.

Следствие для функциональных тестов: BrowserKit не исполняет JavaScript,
поэтому cookie не генерируется, а поле `_token` не участвует в валидации.
Тест на отклонение CSRF-атаки нужно строить через подмену Origin
(`HTTP_ORIGIN => 'https://evil.example'`), а не через испорченный токен —
ожидаемый код ответа при этом 422.

## Обновления PAC-файла у клиентов

Ссылка стабильна: путь не меняется при каждом редактировании списка,
поэтому «информировать клиентов о новом пути» не требуется — такой канал
в протоколе PAC в любом случае отсутствует. Свежесть файла обеспечивают
HTTP-заголовки:

- `ETag` — SHA-256 от содержимого сгенерированного PAC. Клиент шлёт
  `If-None-Match`, сервер отвечает `304 Not Modified`, если файл не менялся:
  перепроверка остаётся дешёвой даже при `Cache-Control: no-cache`.
- `Last-Modified` — дата последнего изменения правил (из `updatedAt`),
  для клиентов, опирающихся на `If-Modified-Since`.

Поля `updatedAt` у сущностей `ProxyServer` и `PacRule` — основа
вычисления `Last-Modified` и условных ответов `304`; без них кэширование
на стороне сервера работать не будет.

Ограничение самого PAC (обойти его нельзя): браузер применяет новое
содержимое **после перезапуска или смены сети**. Это нормально — частые
правки правил не требуют частой перенастройки клиентов.

### Настройка клиентов

- **вручную** — скопировать ссылку с токеном и указать её в настройках
  прокси браузера или системных настройках («URL автоматической настройки» /
  Auto-config URL). Один раз: URL при правках правил не меняется.
- **через WPAD** — если в сети настроен WPAD, ссылка на proxy.pac должна
  отдаваться с него, тогда браузеры подхватят файл автоматически.
  Сам PAC Manager WPAD-сервер не поднимает — это задача внешней
  инфраструктуры.

### Ротация токена

Если ссылка скомпрометирована, достаточно сменить значение переменной
окружения с токеном и разослать клиентам новую ссылку — правки кода и
маршрута не требуются.

### Проверка

Предпросмотр с подсветкой — `/pac-preview` (требует авторизацию). Для
проверки «что реально отдаёт браузеру»:

```bash
curl -s http://localhost:8080/{en,ru}/pac/{token}/proxy.pac | head -20
```

Ответ должен совпадать с выводом `app:pac:generate --dry-run`. При повторном
запросе с заголовком `If-None-Match` должен приходить `304 Not Modified`.

## Тесты

```bash
# весь набор
docker compose exec php ./vendor/bin/phpunit --testdox

# отдельный suite
docker compose exec php ./vendor/bin/phpunit tests/Functional/RuleEditTest.php --testdox
docker compose exec php ./vendor/bin/phpunit tests/Unit/PacFileParserTest.php --testdox
```

Функциональные тесты поднимают изолированное окружение (`--env=test`);
для тестовой БД миграции применяются отдельно от боевой.

Нюансы, связанные с локализованными маршрутами:

- `generateUrl()` контроллера в тестовом классе недоступен — URL берите
  из сервиса роутера:

  ```php
  $url = static::getContainer()->get('router')->generate('app_pac_import');
  ```

  При наличии дефолта `_locale: ru` в `routes.yaml` дополнительных
  параметров не требуется; иначе передавайте `['_locale' => 'ru']` явно.
- CSRF-проверка в тестах — через подмену Origin (см. раздел
  «Безопасность: CSRF-защита форм»), а не через испорченный токен.

## База данных: PostgreSQL и MySQL

По умолчанию проект работает на PostgreSQL — на него рассчитаны миграции
и тесты. Переход на MySQL/MariaDB делается только конфигурацией:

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

Три момента, без которых ничего не заработает:

- схема `mysql://` — по ней Doctrine выбирает драйвер PDO;
- `serverVersion=8.4` — без него Doctrine пытается запросить версию базы на
  этапе компиляции контейнера и падает, если база ещё не поднята;
- `charset=utf8mb4` — дефолтная схема Doctrine для MySQL иногда даёт
  3-байтовый `utf8`, и часть юникода (эмодзи) не сохраняется.

Entrypoint менять не нужно: ожидание базы в нём проверяет TCP-порт из
`DATABASE_URL` и одинаково работает для обеих СУБД.

Нюансы переноса:

- `jsonb` в MySQL не существует — используется `json`;
- `uuid` по умолчанию станет `CHAR(36)`;
- на Linux MySQL по умолчанию регистрозависим к именам таблиц — если в
  проекте есть «сырые» SQL-запросы, проверьте их;
- схему переносите миграциями на пустую базу, а не дампом.

## Переменные окружения

Пример `.env.local` (в репозиторий не коммитится, реальные значения —
только в продакшене):

```env
DATABASE_URL="postgresql://db_user:db_password@db:5432/proxy_db?serverVersion=15"
APP_SECRET="change_this_to_a_random_secret"
PAC_TOKEN="long-random-token-for-pac-url"
PAC_FILENAME="proxy.pac"
APP_VERSION="1.0.1"
DEFAULT_LOCALE="ru"
```

Для разработки можно использовать фиктивные значения — реальные подставляются
при деплое из переменных окружения сервера.

## Полезные команды

```bash
docker compose exec php php bin/console cache:clear
docker compose exec php php bin/console doctrine:migrations:diff
docker compose exec php php bin/console doctrine:migrations:migrate

# просмотр содержимого таблиц
docker compose exec php php bin/console dbal:run-sql "SELECT id, name, host, port, scheme FROM proxy_server"
```

## Лицензия

Проект распространяется под лицензией MIT (файл `LICENSE`).

## Как внести вклад

1. Создайте форк репозитория.
2. Внесите изменения и напишите тесты для новой функциональности.
3. Отправьте Pull Request с описанием изменений и результатами тестов.

## Версия

Текущая версия: `v1.0.1`  
Версия задаётся в переменной окружения `APP_VERSION` и доступна:

- в футере веб-интерфейса;
- по эндпоинту `/api/health` (JSON);
- через CLI: `docker compose exec php php bin/console app:pac:generate --about`.

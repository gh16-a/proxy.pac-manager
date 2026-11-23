# PAC Manager

Веб-интерфейс для генерации proxy.pac: Symfony 7 + PostgreSQL, раздача через nginx,
всё в docker compose. Рассчитано на одиночный локальный сервер.

## Что внутри

- редактирование списка прокси-серверов (host:port, вкл/выкл, комментарий);
- правила «домен -> прокси» с приоритетом и проверкой хоста прямо на странице;
- генерация proxy.pac по адресу `/proxy.pac` (без авторизации) + консольная команда
  для записи файла на диск;
- авторизация (Symfony Security), админ создаётся автоматически при старте.

## Быстрый старт

```bash
# 1. Отредактируйте .env: пароли и APP_SECRET (случайная строка 32+ символов)

# 2. Запуск
docker compose up -d --build

# 3. Проверка
docker compose ps
curl -s http://<IP-СЕРВЕРА>/proxy.pac | head

# 4. Интерфейс
http://<IP-СЕРВЕРА>/login  (логин/пароль из .env: ADMIN_EMAIL / ADMIN_PASSWORD)
```

Первый старт дольше: composer скачивает зависимости при сборке образа.

## Раздача PAC клиентам

- Chrome/Edge: Настройки -> Система -> Настройки прокси -> «Использовать сценарий настройки»
- Firefox: Настройки -> Параметры сети -> URL автоматической настройки службы прокси
- Windows целиком: GPO Internet Explorer -> Automatic configuration

Если есть DNS-запись (например, pac.corp.local) — указывайте её, а не IP.

## Обслуживание

```bash
# логи
docker compose logs -f php

# экспорт PAC в файл (для раздачи без PHP)
docker compose exec php php bin/console app:pac:generate /var/www/var/proxy.pac

# смена пароля админа (команда обновляет пароль существующего пользователя)
docker compose exec php php bin/console app:create-admin admin@example.com новый_пароль

# перезапуск после правки конфигов/кода (при монтировании ./:/var/www достаточно кеша)
docker compose exec php php bin/console cache:clear
docker compose restart php
```

## Бэкап (cron на хосте)

```cron
0 4 * * * root docker compose -f /opt/pac-manager/docker-compose.yaml exec -T db pg_dump -U pac pac | gzip > /opt/backups/pac-$(date +\%Y\%m\%d).sql.gz && find /opt/backups -name 'pac-*.sql.gz' -mtime +14 -delete
```

Восстановление:

```bash
gunzip < /opt/backups/pac-YYYYMMDD.sql.gz | docker compose exec -T db psql -U pac pac
```

Бэкапы храните на другом носителе/сервере — копия на том же диске не считается.

## Логика PAC-файла

- правило без звёздочки ловит домен и все его поддомены (`example.com` -> `api.example.com`);
- со звёздочкой — маска, где `*` не переходит через точку (`*.example.org`);
- приоритет: меньшее число проверяется раньше;
- localhost, 127.*, 10.*, 192.168.*, 172.16-31.* и link-local всегда DIRECT.

## Примечания по docker

- код монтируется в контейнер целиком (`./:/var/www`), vendor живёт в отдельном
  именованном томе — правки на хосте видны сразу;
- при обновлении composer.json пересоздайте том vendor:
  `docker compose down && docker volume rm <проект>_vendor_data && docker compose up -d --build`;
- firewall: открыть 22 и 80 из локальной сети, порт базы наружу не публикуется.

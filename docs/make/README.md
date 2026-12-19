# Справочник команд `Makefile`

[English version](README.en.md)

Полный список доступных целей `make` для управления окружением, Docker-контейнерами, базой данных, резервными копиями и тестированием.

## Первичная настройка
* [`make env-init`](env-init.md) — создание локального файла `.env.local` с генерацией секретов и подбором свободного порта
* [`make admin-init`](admin-init.md) — создание учётной записи администратора из переменных `.env`
* [`make env-setup`](env-setup.md) — полное развёртывание проекта с нуля одной командой

## Команды приложения
* [`make app-admin-create`](app-admin-create.md) — создание нового администратора (`app:create-admin`)
* [`make app-pac-generate`](app-pac-generate.md) — генерация PAC-файла (`app:pac:generate`, по умолчанию `--dry-run`)

## Управление Docker
* [`make up`](up.md) — запуск контейнеров в фоновом режиме
* [`make build`](build.md) — пересборка образов и запуск контейнеров
* [`make deploy`](deploy.md) — обновление кода, затем определение APP_VERSION по Git-тегам для пересборки образов и запуска контейнеров
* [`make update-images`](update-images.md) — обновление образов Docker для пересборки образов и запуска контейнеров
* [`make down`](down.md) — остановка и удаление контейнеров с сохранением данных
* [`make down-volumes`](down-volumes.md) — остановка контейнеров с полным удалением томов и данных БД
* [`make restart`](restart.md) — перезапуск всех контейнеров проекта
* [`make ps`](ps.md) — просмотр списка и статуса контейнеров
* [`make logs`](logs.md) — потоковый просмотр логов контейнеров
* [`make shell`](shell.md) — вход в интерактивную оболочку (`sh`) PHP-контейнера

## Symfony и Composer
* [`make php`](php.md) — запуск PHP внутри контейнера с поддержкой произвольных аргументов
* [`make sf`](sf.md) — выполнение консольных команд Symfony (`bin/console`)
* [`make cc`](cc.md) — очистка кэша Symfony (`cache:clear`)
* [`make composer`](composer.md) — выполнение команд Composer внутри контейнера
* [`make install`](install.md) — установка PHP-зависимостей (`composer install`)

## База данных
* [`make migrate`](migrate.md) — применение миграций Doctrine
* [`make diff`](diff.md) — генерация новой миграции по изменениям в сущностях
* [`make status`](status.md) — проверка статуса миграций
* [`make fixtures`](fixtures.md) — загрузка тестовых данных (фикстур)
* [`make db-reset`](db-reset.md) — полное пересоздание базы данных с нуля

## Резервное копирование
* [`make db-backup`](db-backup.md) — создание сжатого дампа БД и ротация старых копий
* [`make db-backups`](db-backups.md) — просмотр списка доступных резервных копий
* [`make db-restore`](db-restore.md) — восстановление базы данных из дампа

## Состояние и диагностика
* [`make health`](health.md) — проверка работоспособности контейнеров, портов и HTTP-ответа

## Тестирование и качество кода
* [`make tests`](tests.md) — запуск тестов PHPUnit
* [`make tests-dox`](tests-dox.md) — запуск тестов в формате `--testdox`
* [`make ti`](ti.md) — интерактивный запуск тестов PHPUnit в цикле (`tests/interactive.sh`)
* [`make stan`](stan.md) — статический анализ кода через PHPStan
* [`make cs-fix`](cs-fix.md) — автоматическое форматирование кода через PHP CS Fixer

## Справка
* [`make help`](help.md) — вывод списка всех команд с локализованным описанием

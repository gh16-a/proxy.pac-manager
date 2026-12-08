## Запуск PHP внутри Docker (`make php`)

[English version](php.en.md)

Команда `make php` позволяет выполнять любые PHP-скрипты, консольные команды Symfony и тесты PHPUnit внутри контейнера без необходимости каждый раз писать `docker compose exec`.

### Базовое использование

Передавайте аргументы сразу после `make php`:

```bash
# Запуск консольных команд Symfony
make php bin/console cache:clear
make php bin/console doctrine:migrations:migrate

# Запуск тестов PHPUnit
make php bin/phpunit
make php bin/phpunit tests/Unit/PacGeneratorTest.php --filter testCidr
```

### Передача флагов, конфликтующих с `make` (например, `-v`, `-r`, `-m`)

Утилита `make` имеет собственные короткие флаги (например, `-v` выведет версию GNU Make). Чтобы передать такие флаги напрямую в PHP, используйте разделитель `--`:

```bash
make php -- -v
make php -- -m
make php -- -r 'var_dump(123);'
```

### Передача сложных строк с пробелами и кавычками (`ARGS`)

Если в аргументе содержатся пробелы внутри кавычек или сложные конструкции, передавайте их через переменную `ARGS` в одинарных кавычках:

```bash
make php ARGS='-r "echo \"Hello, world\" . PHP_EOL;"'
```

# `make tests`

[English version](tests.en.md)

Запускает тесты PHPUnit в окружении `APP_ENV=test` с автоматическим созданием тестовой БД и накатыванием миграций.

## Использование
```bash
make tests
make tests tests/Unit/PacGeneratorTest.php
make tests --filter testCidr
TESTS_DB_RECREATE=1 make tests
```

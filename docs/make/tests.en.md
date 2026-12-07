# `make tests`

[Русская версия](tests.md)

Runs PHPUnit tests in the `APP_ENV=test` environment, automatically creating the test database and applying migrations beforehand.

## Usage
```bash
make tests
make tests tests/Unit/PacGeneratorTest.php
make tests --filter testCidr
TESTS_DB_RECREATE=1 make tests
```

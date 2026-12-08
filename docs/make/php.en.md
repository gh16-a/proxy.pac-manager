## Running PHP inside Docker (`make php`)

[Русская версия](php.md)

The `make php` target provides a convenient wrapper to execute PHP scripts, Symfony console commands, and PHPUnit tests directly inside the container without typing the full `docker compose exec` command.

### Basic Usage

Pass any arguments right after `make php`:

```bash
# Run Symfony console commands
make php bin/console cache:clear
make php bin/console doctrine:migrations:migrate

# Run PHPUnit tests
make php bin/phpunit
make php bin/phpunit tests/Unit/PacGeneratorTest.php --filter testCidr
```

### Passing Flags That Conflict with `make` (e.g., `-v`, `-r`, `-m`)

GNU Make intercepts short flags like `-v` (which prints the Make version). Use `--` to stop `make` from parsing subsequent flags and pass them directly to PHP:

```bash
make php -- -v
make php -- -m
make php -- -r 'var_dump(123);'
```

### Passing Complex Arguments with Spaces and Quotes (`ARGS`)

If an argument contains spaces inside quotes or complex shell expressions, pass it via the `ARGS` variable wrapped in single quotes:

```bash
make php ARGS='-r "echo \"Hello, world\" . PHP_EOL;"'
```

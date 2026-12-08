# `make env-setup`

[Русская версия](env-setup.md)

Performs a complete project setup from scratch in a single command (provided containers are not yet running).

## Execution Steps
1. Checks for `.env.local` (runs `make env-init` if missing).
2. Starts Docker containers (`make up`).
3. Installs Composer dependencies (`make install`).
4. Applies database migrations (`make migrate`).
5. Creates the admin user (`make admin-init`).
6. Verifies service health (`make health`) and warms up the Symfony cache (`cache:warmup`).

## Usage
```bash
make env-setup
```

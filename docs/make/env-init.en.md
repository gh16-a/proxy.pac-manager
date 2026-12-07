# `make env-init`

[Русская версия](env-init.md)

Creates a local `.env.local` configuration file based on `.env.local.example` with automatic secret generation and free port detection.

## What It Does
1. If `.env.local` already exists, prompts for confirmation before overwriting and creates a `.env.local.bak` backup.
2. Offers to preserve the existing database password (`DB_PASSWORD`) if it was previously customized.
3. Finds an available local TCP port starting from `8080` and sets it as `HTTP_PORT`.
4. Generates cryptographically strong random keys for `APP_SECRET`, `PAC_TOKEN`, `ADMIN_PASSWORD`, and `DB_PASSWORD`.

## Usage
```bash
make env-init
```

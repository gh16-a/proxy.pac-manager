# `make update-images`

[Русская версия](update-images.md)

Pulls the latest prebuilt Docker images (`docker compose pull --ignore-pull-failures`), rebuilds the application image with an updated base image without cache (`--pull --no-cache`), recreates the containers (`make build up`), and removes dangling images (`docker image prune -f`). Used to apply security patches for PHP, Nginx, and PostgreSQL without pulling new code from Git.

## Usage
```bash
make update-images
```

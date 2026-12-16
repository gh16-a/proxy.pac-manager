# `make deploy`

[Русская версия](deploy.md)

Force-syncs tags (`git fetch --tags --force`), pulls the latest changes from the current upstream branch (`git pull --ff-only`), resolves the current application version (`APP_VERSION`) from Git tags, rebuilds Docker images with the new version, restarts containers, and runs database migrations (`make migrate`).

> **Notes:**
> * `git fetch --tags --force` safely updates tags even if a release on GitHub was deleted and recreated on a different commit.
> * The `--ff-only` flag prevents accidental merge commits and conflicts on the server by aborting the deployment if the local branch history has diverged.
> * The version is extracted from the latest `v*` tag without the `v` prefix and `-g` marker (e.g., `1.3.1` or `1.3.1-5-eb5646c`) and baked into the Symfony cache for `ETag` invalidation.

## Usage
```bash
make deploy
```
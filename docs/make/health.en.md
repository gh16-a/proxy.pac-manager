# `make health`

[Русская версия](health.md)

Checks the health of the deployed application:
1. Verifies that the PHP container is running.
2. Checks that the web container (`nginx`) is listening on its port.
3. Sends a local HTTP request and prints the response status code.

## Usage
```bash
make health
```

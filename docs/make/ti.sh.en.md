## Interactive Test Runner (`make ti`)

[Русская версия](ti.sh.md)

The `make ti` command (a wrapper around `tests/interactive.sh`) provides an interactive loop for running PHPUnit tests quickly without retyping commands.

### Usage

1. **Interactive Menu (select from list):**
   ```bash
   make ti
   ```
   Opens a menu allowing you to run the entire test suite, pick a specific `testsuite` defined in `phpunit.xml`, or select an individual test file.

2. **Quick Launch by File Name (or partial match):**
   ```bash
   make ti PacGenerator
   ```
   Automatically locates the matching test file (e.g., `tests/Unit/PacGeneratorTest.php`). If multiple files match, it prompts you to pick one.

3. **Run a Specific Test Method (`--filter`):**
   ```bash
   # Within a specific test file
   make ti PacGenerator testCidr

   # Across all tests (if no matching file name is found)
   make ti testCidr
   ```

*(If needed, you can also run the script directly without `make`: `sh tests/interactive.sh`).*

### Hotkeys After Test Execution

Once a test run finishes, the runner waits for a single keypress (no need to press `Enter` to confirm):

| Key | Action |
| :--- | :--- |
| **`Enter`** / **`Space`** / **`y`** | Re-run the last test command with current settings |
| **`f`** | Pick a test method from the current file for `--filter` (or enter manually / reset) |
| **`a`** | Switch to running all tests across the project (resets active filter) |
| **`c`** | Return to the main menu to choose another file or `testsuite` |
| **`q`** | Quit the test runner |

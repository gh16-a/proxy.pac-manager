# Section headers for make help
SEC_SETUP   = Application Deployment
SEC_APP     = Application Commands
SEC_DOCKER  = Docker Management
SEC_SYMFONY = Symfony Console & Composer
SEC_DB      = Database (Doctrine)
SEC_STATE	= State
SEC_QA      = Tests & Code Quality
SEC_HELP    = Help

# Texts for make help
HELP_USAGE  = Usage:
HELP_CMD    = <target>
HELP_AVAIL  = Available targets:

# Target descriptions
DESC_APP_ADMIN_CREATE = Create a user with ROLE_ADMIN or update existing password (make app-admin-create ARGS="--help")
DESC_APP_PAC_GENERATE = Generate proxy.pac from current rules (defaults to --dry-run)
DESC_UP               = Start containers in background
DESC_BUILD            = Rebuild images and start containers
DESC_DEPLOY			  = Pull code, rebuild images with APP_VERSION and restart containers, runs database migrations
DESC_UPDATE_IMAGES := Pull latest Docker images, rebuild without cache and restart containers
DESC_DOWN             = Stop and remove containers
DESC_RESTART          = Restart containers
DESC_PS               = Show status of running containers
DESC_LOGS             = Show logs (make logs nginx or make logs ARGS="--tail=100")
DESC_SHELL            = Enter sh shell inside PHP container
DESC_PHP              = Run PHP inside the Docker container
DESC_SF               = Run Symfony Console command (make sf debug:router)
DESC_CC               = Clear Symfony cache (make cc ARGS="--env=prod")
DESC_COMPOSER         = Run Composer command (make composer ARGS="require ...")
DESC_INSTALL          = Install dependencies via Composer
DESC_MIGRATE          = Apply database migrations
DESC_DIFF             = Generate a new migration from Entity changes
DESC_STATUS           = Show database migration status
DESC_FIXTURES         = Load database fixtures (forbidden in prod)
DESC_DB_RESET         = Drop, recreate database and load fixtures (with confirmation)
DESC_TI               = Interactive PHPUnit test runner (make ti [file] [method])
DESC_TESTS            = Run PHPUnit (make tests UserTest or make tests ARGS="--filter UserTest")
DESC_TESTS_DOX        = Run PHPUnit with verbose output (--testdox)
DESC_STAN             = Run PHPStan static analysis
DESC_CS_FIX           = Format code using PHP-CS-Fixer
DESC_HELP             = Show list of all available targets

# Errors, warnings and logs
MSG_ERR_PROD_HOST      = [ERROR] Command forbidden: APP_ENV=prod is set on host!
MSG_ERR_PROD_CONTAINER = [ERROR] Command forbidden: APP_ENV=prod is set inside '$(PHP_CONTAINER)' container!
MSG_CONFIRM_RESET      = [WARNING] You are about to completely drop and recreate the DB (APP_ENV=$(APP_ENV)). Continue? [y/N]:
MSG_CANCELLED          = Operation cancelled.
MSG_RUN_TESTS_DB_DROP  = --- Running test database recreation ---

DESC_HEALTH         = Check if the application is running and responding over HTTP
MSG_ERR_NOT_RUNNING = [ERROR] Container '$(PHP_CONTAINER)' is not running. Run 'make up' first
MSG_ERR_ALREADY_RUNNING = [ERROR] Command forbidden: container '$(PHP_CONTAINER)' is already running! Run 'make down' first
MSG_HEALTH_DOWN     = [ERROR] Application is down (containers are not running)
MSG_HEALTH_NO_HTTP  = [WARNING] Containers are up, but web server is not responding at
MSG_HEALTH_OK       = [OK] Application is up and running at
MSG_HEALTH_NO_PORT = [WARNING] PHP container is up, but service '$(WEB_CONTAINER)' has no published port 80
MSG_HEALTH_PUBLIC_WARN = [WARNING] Web server is bound to all network interfaces and is accessible externally!

DESC_ENV_INIT   = Create .env.local from template and generate random secrets
MSG_ENV_CONFIRM_OVERWRITE = [WARNING] .env.local already exists. Overwrite it with new values? [y/N]:
MSG_ENV_BACKUP_CREATED    = [INFO] Backup saved to .env.local.bak
MSG_ENV_CREATED = [OK] .env.local created with generated random secrets.
DESC_ENV_SETUP = Deploy application components (containers, required packages, DB tables, admin account)

MSG_CONFIRM_CREATE_ENV = [WARNING] .env.local file not found. Create it automatically (make env-init)? [y/N]:
MSG_ERR_NO_ENV_LOCAL   = [ERROR] Cannot proceed without .env.local. Run 'make env-init' manually.

DESC_DOWN_VOLUMES        = Stop containers, remove volumes and local DB data directory (if set)
MSG_REMOVING_PG_DIR      = [INFO] Removing local PostgreSQL data directory
MSG_ENV_KEEP_DB_PASS     = [DB] Keep existing POSTGRES_PASSWORD from previous .env.local (recommended if DB volume already exists)? [Y/n]:
MSG_ENV_DB_KEPT_PASS_INFO = [INFO] Previous DB password preserved — existing PostgreSQL volume remains compatible.
MSG_ENV_DB_NEW_PASS_WARN = [WARNING] A NEW DB password was generated! If PostgreSQL data already existed (in a Docker volume or host bind-mount directory), wipe it before starting (via 'make down-volumes' or manually), otherwise DB authentication will fail.

SEC_BACKUP                  = Database Backups
DESC_DB_BACKUP     			= Create a compressed $(DB_TYPE) dump and remove backups older than $(BACKUP_KEEP_DAYS)d (keeping min $(BACKUP_MIN_KEEP))
DESC_DB_BACKUPS             = List available database backups (size and timestamp)
DESC_DB_RESTORE             = Restore DB from dump (defaults to the latest backup)
MSG_ERR_UNSUPPORTED_DB_TYPE = [ERROR] Unsupported DB_TYPE: $(DB_TYPE). Use postgres, mysql, or sqlite.
MSG_ERR_NO_BACKUP_FILE      = [ERROR] Backup file not found. Specify path: make db-restore var/backups/filename.sql.gz
MSG_BACKUP_SAVED            = [OK] Backup saved:
MSG_BACKUP_ROTATED 			= [INFO] Old backups rotated
MSG_BACKUPS_EMPTY           = [INFO] No $(DB_TYPE) backups found in directory
MSG_BACKUPS_LIST            = Available $(DB_TYPE) backups (newest first)
MSG_BACKUPS_HINT            = To restore, run: make db-restore <file_path> (or omit argument for the latest one)
MSG_RESTORE_START           = [INFO] Restoring $(DB_TYPE) database from
MSG_RESTORE_SAVED           = [OK] Database $(DB_TYPE) successfully restored from

MSG_ERR_NOT_TEST_ENV = [ERROR] Command allowed only in test environment (current APP_ENV=$(APP_ENV)). Run with APP_ENV=test!
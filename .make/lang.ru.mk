# Заголовки секций для make help
SEC_SETUP   = Разворачивание приложения
SEC_APP     = Команды приложения
SEC_DOCKER  = Управление Docker
SEC_SYMFONY = Symfony Console & Composer
SEC_DB      = База данных (Doctrine)
SEC_STATE	= Состояние
SEC_QA      = Тесты и качество кода
SEC_HELP    = Справка

# Тексты для make help
HELP_USAGE  = Использование:
HELP_CMD    = <команда>
HELP_AVAIL  = Доступные команды:

# Описания целей
DESC_APP_ADMIN_CREATE = Создаёт пользователя с ROLE_ADMIN или обновляет пароль (make app-admin-create ARGS="--help")
DESC_APP_PAC_GENERATE = Генерирует proxy.pac из текущих правил (по умолчанию --dry-run)
DESC_UP               = Запустить контейнеры в фоновом режиме
DESC_BUILD            = Пересобрать образы и запустить контейнеры
DESC_DEPLOY =  Обновить код, пересобрать образы с APP_VERSION и перезапустить контейнеры, запуск миграции БД
DESC_UPDATE_IMAGES =  Обновить образы Docker, пересобрать без кэша и перезапустить контейнеры
DESC_DOWN             = Остановить и удалить контейнеры
DESC_RESTART          = Перезапустить контейнеры
DESC_PS               = Показать статус запущенных контейнеров
DESC_LOGS             = Показать логи (make logs nginx или make logs ARGS="--tail=100")
DESC_SHELL            = Войти в sh внутри PHP-контейнера
DESC_PHP              = Запуск PHP внутри Docker-контейнера
DESC_SF               = Выполнить команду Symfony Console (make sf debug:router)
DESC_CC               = Очистить кэш Symfony (make cc ARGS="--env=prod")
DESC_COMPOSER         = Выполнить команду Composer (make composer ARGS="require ...")
DESC_INSTALL          = Установить зависимости через Composer
DESC_MIGRATE          = Применить миграции БД
DESC_DIFF             = Сгенерировать новую миграцию по изменениям в Entity
DESC_STATUS           = Состояние миграций БД
DESC_FIXTURES         = Загрузить фикстуры в БД (только не в prod)
DESC_DB_RESET         = Полностью пересоздать БД и залить фикстуры (с подтверждением)
DESC_TI               = Интерактивный запуск тестов (make ti [файл] [метод])
DESC_TESTS            = Запустить PHPUnit (make tests UserTest или make tests ARGS="--filter UserTest")
DESC_TESTS_DOX        = Запустить PHPUnit с подробным выводом (--testdox)
DESC_STAN             = Запустить статический анализ PHPStan
DESC_CS_FIX           = Отформатировать код через PHP-CS-Fixer
DESC_HELP             = Показать список всех доступных команд

# Сообщения об ошибках, предупреждения и логи
MSG_ERR_PROD_HOST      = [ОШИБКА] Команда запрещена: на хосте установлен APP_ENV=prod!
MSG_ERR_PROD_CONTAINER = [ОШИБКА] Команда запрещена: внутри контейнера '$(PHP_CONTAINER)' установлен APP_ENV=prod!
MSG_CONFIRM_RESET      = [ВНИМАНИЕ] Вы собираетесь полностью удалить и пересоздать БД (APP_ENV=$(APP_ENV)). Продолжить? [y/N]:
MSG_CANCELLED          = Операция отменена.
MSG_RUN_TESTS_DB_DROP  = --- Запуск пересоздания тестовой БД ---

DESC_HEALTH         = Проверить, запущено ли приложение и отвечает ли веб-сервер
MSG_ERR_NOT_RUNNING = [ОШИБКА] Контейнер '$(PHP_CONTAINER)' не запущен. Сначала выполните 'make up'
MSG_ERR_ALREADY_RUNNING = [ОШИБКА] Команда запрещена: контейнер '$(PHP_CONTAINER)' уже запущен! Сначала выполните 'make down'
MSG_HEALTH_DOWN     = [ОШИБКА] Приложение остановлено (контейнеры не запущены)
MSG_HEALTH_NO_HTTP  = [ВНИМАНИЕ] Контейнеры запущены, но веб-сервер не отвечает по адресу
MSG_HEALTH_OK       = [OK] Приложение запущено и доступно по адресу
MSG_HEALTH_NO_PORT = [ВНИМАНИЕ] Контейнер PHP запущен, но сервис '$(WEB_CONTAINER)' не пробросил порт 80 на хост
MSG_HEALTH_PUBLIC_WARN = [ВНИМАНИЕ] Веб-сервер слушает на всех сетевых интерфейсах и доступен извне!

DESC_ENV_INIT   = Создать .env.local из шаблона и сгенерировать случайные секреты
MSG_ENV_CONFIRM_OVERWRITE = [ВНИМАНИЕ] Файл .env.local уже существует. Перезаписать его новыми значениями? [y/N]:
MSG_ENV_BACKUP_CREATED    = [INFO] Резервная копия сохранена в .env.local.bak
MSG_ENV_CREATED = [OK] Файл .env.local создан со сгенерированными случайными секретами.
DESC_ENV_SETUP = Разворачивание компонентов приложения (контейнеры, необходимые пакеты, таблицы БД, учетная запись администратора)

MSG_CONFIRM_CREATE_ENV = [ВНИМАНИЕ] Файл .env.local не найден. Создать его автоматически (make env-init)? [y/N]:
MSG_ERR_NO_ENV_LOCAL   = [ОШИБКА] Запуск невозможен без .env.local. Выполните 'make env-init' вручную.

DESC_DOWN_VOLUMES        = Остановить контейнеры, удалить volumes и локальную папку данных БД (если задана)
MSG_REMOVING_PG_DIR      = [INFO] Удаление локальной директории данных PostgreSQL
MSG_ENV_KEEP_DB_PASS     = [БД] Сохранить текущий POSTGRES_PASSWORD из старого .env.local (рекомендуется, если volume БД уже существует)? [Y/n]:
MSG_ENV_DB_KEPT_PASS_INFO = [INFO] Старый пароль БД сохранён — существующий volume PostgreSQL продолжит работать.
MSG_ENV_DB_NEW_PASS_WARN = [ВНИМАНИЕ] Сгенерирован НОВЫЙ пароль БД! Если данные PostgreSQL уже существовали (в Docker volume или примонтированной папке на диске), очистите их перед запуском (make down-volumes или вручную), иначе авторизация в БД завершится ошибкой.

SEC_BACKUP                  = Резервное копирование БД
DESC_DB_BACKUP     			= Создать сжатый дамп БД ($(DB_TYPE)) и удалить копии старше $(BACKUP_KEEP_DAYS) дн. (оставляя мин. $(BACKUP_MIN_KEEP))
DESC_DB_BACKUPS             = Показать список доступных резервных копий БД (размер и дата)
DESC_DB_RESTORE             = Восстановить БД из дампа (по умолчанию — из самого свежего)
MSG_ERR_UNSUPPORTED_DB_TYPE = [ОШИБКА] Неподдерживаемый DB_TYPE: $(DB_TYPE). Используйте postgres, mysql или sqlite.
MSG_ERR_NO_BACKUP_FILE      = [ОШИБКА] Файл резервной копии не найден. Укажите путь: make db-restore var/backups/имя_файла.sql.gz
MSG_BACKUP_SAVED            = [OK] Резервная копия сохранена:
MSG_BACKUP_ROTATED 			= [INFO] Старые резервные копии удалены
MSG_BACKUPS_EMPTY           = [INFO] Резервные копии для $(DB_TYPE) не найдены в директории
MSG_BACKUPS_LIST            = Доступные резервные копии $(DB_TYPE) (от новых к старым)
MSG_BACKUPS_HINT            = Для восстановления выполните: make db-restore <путь_к_файлу> (или без аргументов для последнего)
MSG_RESTORE_START           = [INFO] Восстановление базы данных $(DB_TYPE) из
MSG_RESTORE_SAVED           = [OK] База $(DB_TYPE) успешно восстановлена из

MSG_ERR_NOT_TEST_ENV = [ОШИБКА] Команда разрешена только в тестовом окружении (текущий APP_ENV=$(APP_ENV)). Запустите с APP_ENV=test!

#!/bin/sh
#
[ -n "$ZSH_VERSION" ] && emulate -L sh
unset ARGS

# Автоматически переходим в корень проекта (на уровень выше папки tests/)
SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
cd "$SCRIPT_DIR/.." || exit 1

export LC_ALL=C.UTF-8
export LANG=C.UTF-8

# === Настройки ===
PHPUNIT_CMD="make tests -- --testdox"
PHP_CMD="make php"
TESTS_DIR="tests"
ALL_LABEL="[ ALL TESTS (full run) ]"
SUITE_PREFIX="[SUITE] "
# =================

TARGET=""
FILTER_ARG=""
SELECTED_ITEM=""

# Универсальная функция выбора элемента из списка
choose_from_list() {
    list="$1"
    i=1
    printf "%s\n" "$list" | while IFS= read -r line; do
        [ -z "$line" ] && continue
        printf "%d) %s\n" "$i" "$line"
        i=$((i + 1))
    done

    total=$(printf "%s\n" "$list" | grep -c .)
    while :; do
        printf "Введите номер (1-%d): " "$total"
        read -r num
        case "$num" in
            ''|*[!0-9]*) echo "Введите корректное число." ;;
            *)
                if [ "$num" -ge 1 ] && [ "$num" -le "$total" ]; then
                    SELECTED_ITEM=$(printf "%s\n" "$list" | sed -n "${num}p")
                    break
                else
                    echo "Число вне диапазона."
                fi
                ;;
        esac
    done
}

# Функция получения списка testsuite из phpunit.xml или phpunit.xml.dist (через PHP XML)
get_suites() {
    CONF=""
    if [ -f "phpunit.xml" ]; then
        CONF="phpunit.xml"
    elif [ -f "phpunit.dist.xml" ]; then
        CONF="phpunit.dist.xml"
    elif [ -f "phpunit.xml.dist" ]; then
        CONF="phpunit.xml.dist"
    fi

    if [ -n "$CONF" ]; then
        # Передаём XML через stdin (< "$CONF"), а код без пробелов и кавычек через base64
        CODE=$(printf '%s' '
            $xml = simplexml_load_string(stream_get_contents(STDIN));
            if ($xml && isset($xml->testsuites->testsuite)) {
                foreach ($xml->testsuites->testsuite as $s) {
                    echo "[SUITE] " . (string)$s["name"] . PHP_EOL;
                }
            }
        ' | base64 | tr -d '\n')

        $PHP_CMD -- -r "eval(base64_decode('$CODE'));" < "$CONF" 2>/dev/null
    fi
}

# Функция интерактивного выбора метода для --filter
choose_filter() {
    CLEAR_FILTER_LABEL="[ Сбросить фильтр (все методы) ]"
    MANUAL_FILTER_LABEL="[ Ввести фильтр вручную ]"

    METHODS=""
    case "$TARGET" in
        "$ALL_LABEL"|"$SUITE_PREFIX"*) ;;
        *)
            if [ -f "$TARGET" ]; then
                METHODS=$(grep -E 'public[[:space:]]+function[[:space:]]+test[A-Za-z0-9_]+' "$TARGET" \
                    | sed -E 's/.*function[[:space:]]+(test[A-Za-z0-9_]+).*/\1/')
            fi
            ;;
    esac

    if [ -n "$METHODS" ]; then
        FILTER_MENU=$(printf "%s\n%s\n%s" "$CLEAR_FILTER_LABEL" "$MANUAL_FILTER_LABEL" "$METHODS")
        echo "Выберите метод для --filter:"
        choose_from_list "$FILTER_MENU"

        if [ "$SELECTED_ITEM" = "$CLEAR_FILTER_LABEL" ]; then
            FILTER_ARG=""
        elif [ "$SELECTED_ITEM" = "$MANUAL_FILTER_LABEL" ]; then
            printf "Введите строку для --filter: "
            read -r FILTER_ARG
        else
            FILTER_ARG="$SELECTED_ITEM"
        fi
    else
        printf "Введите строку для --filter (пусто — сбросить): "
        read -r FILTER_ARG
    fi
}

# Функция чтения 1 клавиши без Enter (с поддержкой Enter/пробела)
read_key() {
    if [ -t 0 ]; then
        old_stty=$(stty -g)
        stty raw -echo
        key=$(dd bs=1 count=1 2>/dev/null | tr '\r\n' '  ')
        stty "$old_stty"
        if [ "$key" = " " ]; then
            printf "ENTER"
        else
            printf "%s" "$key"
        fi
    else
        read -r key
        if [ -z "$key" ]; then
            printf "ENTER"
        else
            printf "%s" "$key"
        fi
    fi
}

# Разбор аргументов командной строки
if [ -n "$1" ]; then
    if [ -f "$1" ]; then
        TARGET="$1"
    else
        MATCHES=$(find "$TESTS_DIR" -type f \( -name "*${1}*Test.php" -o -name "*${1}*.php" \) 2>/dev/null | sort -u)
        COUNT=$(printf "%s\n" "$MATCHES" | grep -c .)

        if [ "$COUNT" -eq 1 ]; then
            TARGET="$MATCHES"
        elif [ "$COUNT" -gt 1 ]; then
            echo "Найдено несколько совпадений для '$1':"
            choose_from_list "$MATCHES"
            TARGET="$SELECTED_ITEM"
        else
            TARGET="$ALL_LABEL"
            FILTER_ARG="$1"
        fi
    fi

    if [ -n "$2" ]; then
        FILTER_ARG="$2"
    fi
fi

# Если аргументы не переданы — формируем главное меню
if [ -z "$TARGET" ]; then
    SUITES=$(get_suites)
    FOUND=$(find "$TESTS_DIR" -type f -name "*Test.php" 2>/dev/null | sort)

    if [ -z "$FOUND" ] && [ -z "$SUITES" ]; then
        echo "Файлы тестов в папке ${TESTS_DIR}/ не найдены!"
        exit 1
    fi

    MENU="$ALL_LABEL"
    [ -n "$SUITES" ] && MENU=$(printf "%s\n%s" "$MENU" "$SUITES")
    [ -n "$FOUND" ] && MENU=$(printf "%s\n%s" "$MENU" "$FOUND")

    echo "Выберите что запускать:"
    choose_from_list "$MENU"
    TARGET="$SELECTED_ITEM"
fi

# Основной цикл запуска
while :; do
    clear 2>/dev/null || printf "\033c"

    case "$TARGET" in
        "$ALL_LABEL")
            printf "=== Запуск: ALL TESTS"
            if [ -n "$FILTER_ARG" ]; then
                printf " [filter: %s] ===\n" "$FILTER_ARG"
                $PHPUNIT_CMD --filter "$FILTER_ARG"
            else
                printf " ===\n"
                $PHPUNIT_CMD
            fi
            ;;
        "$SUITE_PREFIX"*)
            SUITE_NAME="${TARGET#"$SUITE_PREFIX"}"
            printf "=== Запуск Suite: %s" "$SUITE_NAME"
            if [ -n "$FILTER_ARG" ]; then
                printf " [filter: %s] ===\n" "$FILTER_ARG"
                $PHPUNIT_CMD --testsuite "$SUITE_NAME" --filter "$FILTER_ARG"
            else
                printf " ===\n"
                $PHPUNIT_CMD --testsuite "$SUITE_NAME"
            fi
            ;;
        *)
            printf "=== Запуск: %s" "$TARGET"
            if [ -n "$FILTER_ARG" ]; then
                printf " [filter: %s] ===\n" "$FILTER_ARG"
                $PHPUNIT_CMD "$TARGET" --filter "$FILTER_ARG"
            else
                printf " ===\n"
                $PHPUNIT_CMD "$TARGET"
            fi
            ;;
    esac

    printf "\n[Enter / y] Повтор | [f] Фильтр | [a] Все тесты | [c] Выбрать другой | [q] Выход: "

    while :; do
        k=$(read_key)
        case "$k" in
            ENTER|y|Y)
                echo ""
                break
                ;;
            f|F)
                echo ""
                choose_filter
                break
                ;;
            a|A)
                echo ""
                TARGET="$ALL_LABEL"
                FILTER_ARG=""
                break
                ;;
            c|C)
                echo ""
                exec "$0"
                ;;
            q|Q)
                printf "\nВыход.\n"
                exit 0
                ;;
        esac
    done
done

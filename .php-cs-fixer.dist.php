<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

return (new Config())
    ->setRiskyAllowed(true) // Нужно для правил вроде strict_types и native_function_invocation
    ->setRules([
        // 1. Современный базовый стандарт (вместо @PSR12)
        '@PER-CS' => true,
        '@PHP82Migration' => true, // Укажите вашу версию PHP (@PHP81Migration,@PHP82Migration ,@PHP83Migration и т.д.)

        // Отключить Yoda-стиль (оставить $var === false вместо false === $var)
        'yoda_style' => false,
        // Оставить постинкремент ($rulesAdded++ вместо ++$rulesAdded)
        'increment_style' => false,
        // Не менять отступы внутри <<<TEXT ... TEXT;
        'heredoc_indentation' => false,
        // Не превращать <<<TEXT в <<<'TEXT' (nowdoc), если внутри нет переменных
        'heredoc_to_nowdoc' => false,

        // 3. Чистота импортов (use)
        'no_unused_imports' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha', 'imports_order' => ['class', 'function', 'const']],
        'global_namespace_import' => [
            'import_classes' => true,
            'import_constants' => false,
            'import_functions' => false,
        ],

        // 4. Аккуратные массивы и запятые (меньше шума в git diff)
        'array_syntax' => ['syntax' => 'short'],
        'trailing_comma_in_multiline' => [
            'elements' => ['arrays', 'arguments', 'parameters', 'match'],
        ],
        'no_whitespace_before_comma_in_array' => true,
        'trim_array_spaces' => true,

        // 5. Современный синтаксис и строгая типизация
        'declare_strict_types' => true, // Добавляет declare(strict_types=1); (уберите, если проект старый!)
        'void_return' => true, // Добавляет : void методам без return
        'nullable_type_declaration_for_default_null_value' => true, // ?string $a = null вместо string $a = null
        'modernize_types_casting' => true, // (int) вместо intval()

        // 6. Читаемость кода и пробелы
        'concat_space' => ['spacing' => 'one'], // 'a' . 'b' вместо 'a'.'b'
        'binary_operator_spaces' => ['default' => 'single_space'],
        'blank_line_before_statement' => [
            'statements' => ['return', 'throw', 'try', 'if', 'switch', 'foreach'],
        ],
        'no_extra_blank_lines' => [
            'tokens' => ['extra', 'throw', 'use', 'curly_brace_block'],
        ],

        // 7. Чистка PHPDoc (убирает бесполезные комментарии, дублирующие типы)
        'no_superfluous_phpdoc_tags' => [
            'allow_mixed' => true,
            'remove_inheritdoc' => true,
        ],
        'phpdoc_trim' => true,
        'phpdoc_align' => ['align' => 'left'], // Не выравнивает теги пробелами в столбик
    ])
    // 💡 by default, Fixer looks for `*.php` files excluding `./vendor/` - here, you can groom this config
    ->setFinder(
        (new Finder())
            ->in([
                __DIR__ . '/src',
                __DIR__ . '/tests',
            ])
            // Если вдруг используете ->in(__DIR__), обязательно исключайте служебные папки:
            ->exclude([
                'var',
                'vendor',
                'tools', // Важно! Чтобы фиксер не полез в свою же папку
                'node_modules',
            ])
            // Исключаем сгенерированные файлы в src/ или config/, если нужно
            ->notPath('Kernel.php')

    )
;

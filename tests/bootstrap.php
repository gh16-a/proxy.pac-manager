<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__);

// Тесты всегда живут в окружении test — независимо от того,
// что стоит в окружении контейнера или в phpunit.xml
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';

require_once $root . '/vendor/autoload.php';

// Каноническая цепочка Symfony: .env → .env.test → .env.test.local
// (.env.local в test пропускается по канону Symfony)
if (is_file($root . '/.env')) {
    (new Dotenv())->bootEnv($root . '/.env');
}

// Гарантия: .env.test.local перекрывает всё, что задали файлы
$localTest = $root . '/.env.test.local';

if (is_file($localTest)) {
    foreach ((new Dotenv())->parse(file_get_contents($localTest)) as $name => $value) {
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
}

ob_start();
passthru(sprintf(
    'APP_ENV=%s php "%s/../bin/console" cache:clear --no-warmup',
    $_ENV['APP_ENV'],
    __DIR__,
));
ob_end_clean();

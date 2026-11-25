<?php
// src/Service/VersionService.php

declare(strict_types=1);

namespace App\Service;

class VersionService
{
    public function __construct(private string $version)
    {
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function isProduction(): bool
    {
        // можно дополнительно проверять APP_ENV, если нужно
        return getenv('APP_ENV') === 'prod';
    }
}

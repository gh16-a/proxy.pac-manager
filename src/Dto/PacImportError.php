<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class PacImportError
{
    public function __construct(
        public string $message,
        public string  $value,
        public ?string  $field = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class PacImportResult
{
    public function __construct(
        public int $proxiesCreated = 0,
        public int  $rulesAdded = 0,
        public int  $rulesSkipped = 0,
        /** @var array<PacImportError> $errors */
        public array $errors = [],
    ) {}

    public function hasData(): bool
    {
        return $this->proxiesCreated > 0
            || $this->rulesAdded > 0
            || $this->rulesSkipped > 0;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }
}

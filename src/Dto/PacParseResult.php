<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class PacParseResult
{
    public function __construct(
        /** @var array<PacRuleImportDto> $rules */
        public array $rules = [],
        /** @var array<PacImportError> $errors */
        public array $errors = [],
    ) {}

    public function hasData(): bool
    {
        return $this->rules !== [];
    }
}

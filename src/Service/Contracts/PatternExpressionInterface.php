<?php

declare(strict_types=1);

namespace App\Service\Contracts;

use App\Enum\PatternType;

interface PatternExpressionInterface
{
    /**
     * генерация шаблона строки условия.
     */
    public function transform(string $pattern, PatternType $type, string $varname = 'host'): string;
}

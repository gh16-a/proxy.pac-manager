<?php

declare(strict_types=1);

namespace App\Service\Tools;

use App\Entity\PacRule;
use App\Enum\PatternType;

final readonly class RulesSorter
{
    /**
     * @param list<PatternType> $endListFilter
     */
    public function __construct(
        private array $endListFilter = [],
    ) {}

    /**
     * @param array<PacRule> $rules
     * @return array<PacRule>
     */
    public function sort(array $rules): array
    {
        $endListFilter = $this->endListFilter;
        $rulesGroups = array_reduce(
            $rules,
            function (array $carry, PacRule $r) use ($endListFilter): array {
                if (in_array($r->getPatternType(), $endListFilter, true)) {
                    $carry['after'][] = $r;
                } else {
                    $carry['before'][] = $r;
                }

                return $carry;
            },
            [],
        );

        return array_merge($rulesGroups['before'] ?? [], $rulesGroups['after'] ?? []);
    }
}

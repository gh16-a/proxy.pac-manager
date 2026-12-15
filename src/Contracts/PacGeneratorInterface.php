<?php

declare(strict_types=1);

namespace App\Contracts;

interface PacGeneratorInterface
{
    public function generate(): string;

    public function eTag(): string;

    public function getVersion(): string;
}

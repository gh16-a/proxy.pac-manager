<?php

declare(strict_types=1);

namespace App\Contracts;

interface PacGeneratorInterface
{
    public function generate(): string;
    public function lastModified(): ?\DateTimeImmutable;
    public function getVersion(): string;
}

<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\SchemeType;
use App\Validator\ProxyHostRequirements;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ProxyServerImportDto
{
    public function __construct(
        #[Assert\NotNull(message: 'form.proxy.scheme.blank')]
        public ?SchemeType $scheme = null,
        #[ProxyHostRequirements()]
        public ?string $host = null,
        #[Assert\NotNull(message: 'form.proxy.port.blank')]
        #[Assert\Range(min: 1, max: 65535, notInRangeMessage: 'form.proxy.port.range')]
        public ?int $port = null,
        public string $field = '',
    ) {}

    public function getScheme(): string
    {
        return $this->scheme->value ?? '';
    }

    public function getHash(): string
    {
        return sha1(json_encode([$this->getScheme(), $this->host, $this->port]));
    }
}

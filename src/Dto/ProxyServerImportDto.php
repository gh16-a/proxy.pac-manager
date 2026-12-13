<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\SchemeType;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ProxyServerImportDto
{
    public function __construct(
        #[Assert\NotNull(message: 'form.proxy.scheme.blank')]
        public ?SchemeType $scheme = null,
        #[Assert\NotBlank(message: 'form.proxy.host.blank')]
        #[Assert\Length(max: 255)]
        #[Assert\AtLeastOneOf([
            new Assert\Ip(version: 'all'),
            new Assert\Hostname(requireTld: false),
        ], message: 'form.proxy.host.invalid')]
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

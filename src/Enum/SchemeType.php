<?php

declare(strict_types=1);

namespace App\Enum;

enum SchemeType: string
{
    case Proxy = 'PROXY';
    case Http = 'HTTP';
    case Https = 'HTTPS';
    case Socks4 = 'SOCKS4';
    case Socks5 = 'SOCKS5';

    public static function fromNormalized(string $value): self
    {
        return self::from(strtoupper(trim($value)));
    }

    public static function tryFromNormalized(string $value): ?self
    {
        return self::tryFrom(strtoupper(trim($value)));
    }

    public function label(): string
    {
        return match ($this) {
            self::Proxy => 'PROXY (HTTP)',
            default => $this->value,
        };
    }
}

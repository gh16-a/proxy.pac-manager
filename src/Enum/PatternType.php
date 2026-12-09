<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum PatternType: string implements TranslatableInterface
{
    case Unknown = 'unknown';
    case Default = 'default';
    case NetIpv4 = 'net_ipv4';
    case NetMask = 'net_mask';
    case NetCidr = 'net_cidr';
    case Wildcards = 'wildcards';
    case Domain = 'domain';
    case DottedDomain = 'dottedDomain';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('pattern_type.' . $this->value, locale: $locale);
    }
}

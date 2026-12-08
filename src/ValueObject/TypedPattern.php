<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\PatternType;
use App\Tools\NetMaskHelper;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Embeddable]
final readonly class TypedPattern
{
    #[ORM\Column(name: 'pattern', type: 'string', length: 255)]
    private string $value;

    public function __construct(string $value)
    {
        if (self::detectType($value) === PatternType::Unknown) {
            throw new InvalidArgumentException(sprintf('Invalid IP pattern: "%s"', $value));
        }
        $this->value = $value;
    }

    public function getType(): PatternType
    {
        return self::detectType($this->value);
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public static function detectType(string $pattern): PatternType
    {
        if (preg_match(
            '#^(\d{1,3}(?:\.\d{1,3}){3})(?:/(\d{1,3}(?:\.\d{1,3}){3}|\d{1,2}))?$#',
            $pattern,
            $matches,
        )) {
            $helper = NetMaskHelper::new();

            if (!$helper->isIpv4Valid($matches[1])) {
                return PatternType::Unknown;
            }

            if (!isset($matches[2])) {
                return  PatternType::NetIpv4;
            }

            $mask = $matches[2];

            if (strpos($mask, '.') === false) {
                if ($mask !== '0' && $mask[0] === '0') {
                    // начинается с 0, но цифр > 1
                    return PatternType::Unknown;
                }

                return ($mask >= 0 && $mask <= 32) ? PatternType::NetCidr : PatternType::Unknown;
            }

            if ($helper->isIpv4Valid($mask) && $helper->isValidSubnetMask($mask)) {
                return PatternType::NetMask;
            }

            return PatternType::Unknown;
        }

        return match (true) {
            (bool) preg_match('/[*?]/', $pattern) => PatternType::Wildcards,
            ($pattern[0] ?? '') === '.' => PatternType::DottedDomain,
            (bool) preg_match('/^[\w-]/', $pattern) => PatternType::Domain,
            default => PatternType::Default,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\PatternType;
use App\Tools\NetMaskHelper;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class TypedPattern
{
    #[ORM\Column(name: 'pattern', type: 'string', length: 255)]
    private string $value;

    public function __construct(string $value)
    {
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
            ($pattern[0] ?? '') === '.' => self::isDomain(substr($pattern, 1))
                ? PatternType::DottedDomain : PatternType::Unknown,
            (bool) preg_match('/^[\w-]/', $pattern) => self::isDomain($pattern)
                ? PatternType::Domain : PatternType::Unknown,
            default => PatternType::Default,
        };
    }

    private static function isDomain(string $pattern): bool
    {
        if (!str_contains($pattern, '.') || strlen($pattern) > 253) {
            return false;
        }

        // Если строка состоит только из цифр и точек — это битый IPv4, а не домен
        if (preg_match('/^[0-9.]+$/', $pattern)) {
            return false;
        }

        $labels = explode('.', $pattern);

        // TLD (последний сегмент) не может состоять только из цифр и должен быть минимум 2 символа
        $tld = end($labels);

        if (ctype_digit($tld) || strlen($tld) < 2) {
            return false;
        }

        foreach ($labels as $label) {
            if ($label === '' || strlen($label) > 63) {
                return false;
            }

            if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/i', $label)) {
                return false;
            }
        }

        return true;
    }
}

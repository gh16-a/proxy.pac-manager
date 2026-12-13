<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\PatternType;
use App\Tools\NetMaskHelper;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

#[ORM\Embeddable]
final class TypedPattern
{
    #[ORM\Column(name: 'pattern', type: 'string', length: 255)]
    public readonly string $value;
    private ?PatternType $type = null;
    private ?PatternType $expectedType = null;

    public function __construct(string $value)
    {
        $this->value = $value;
    }

    public function getType(): PatternType
    {
        $this->detectTypeOnce();

        return $this->type;
    }

    public function getExpectedType(): ?PatternType
    {
        $this->detectTypeOnce();

        return $this->expectedType;
    }

    public function isValidType(): bool
    {
        $type = $this->getType();

        return $type !== PatternType::Unknown && $type !== PatternType::Default;
    }

    /**
     * тексты из домена validators!
     */
    public function getPatternTypeError(): ?TranslatableMessage
    {
        $message = $this->getPatternTypeValueError() ?? $this->getPatternExpectedTypeError();

        return $message ? t($message, [], 'validators') : null;
    }

    private function getPatternTypeValueError(): ?string
    {
        if ($this->value === '') {
            return 'form.rule.pattern.blank';
        }

        return null;
    }

    private function getPatternExpectedTypeError(): ?string
    {
        return match ($this->getType()) {
            PatternType::Default => 'form.rule.pattern.invalid',
            PatternType::Unknown => match ($this->getExpectedType()) {
                null => null,
                PatternType::NetIpv4 => 'form.rule.pattern.invalid_ipv4',
                PatternType::NetCidr => 'form.rule.pattern.invalid_cidr',
                PatternType::NetMask => 'form.rule.pattern.invalid_netmask',
                PatternType::DottedDomain => 'form.rule.pattern.invalid_dotted_domain',
                PatternType::Domain => 'form.rule.pattern.invalid_domain',
                default => 'form.rule.pattern.invalid',
            },
            default => null,
        };
    }

    private function detectTypeOnce(): void
    {
        if ($this->type !== null) {
            return;
        }

        $detectedType = $this->detectType($this->value);
        $this->type = $detectedType['actual'];
        $this->expectedType = $detectedType['expected'] ?? null;
    }

    /**
     * @return array{ actual: PatternType, expected? : PatternType }
     */
    private function detectType(string $pattern): array
    {
        if (preg_match(
            '#^(\d{1,3}(?:\.\d{1,3}){3})(?:/(\d{1,3}(?:\.\d{1,3}){3}|\d{1,2}))?$#',
            $pattern,
            $matches,
        )) {
            $helper = NetMaskHelper::new();

            if (!$helper->isIpv4Valid($matches[1])) {
                return ['expected' => PatternType::NetIpv4, 'actual' => PatternType::Unknown];
            }

            if (!isset($matches[2])) {
                return  ['actual' => PatternType::NetIpv4];
            }

            $mask = $matches[2];

            if (strpos($mask, '.') === false) {
                if ($mask !== '0' && $mask[0] === '0') {
                    // начинается с 0, но цифр > 1
                    return ['expected' => PatternType::NetCidr, 'actual' => PatternType::Unknown];
                }

                $cidr = (int) $mask;

                return ($cidr >= 0 && $cidr <= 32) ? ['actual' => PatternType::NetCidr] : ['expected' => PatternType::NetCidr, 'actual' => PatternType::Unknown];
            }

            if ($helper->isIpv4Valid($mask) && $helper->isValidSubnetMask($mask)) {
                return  ['actual' => PatternType::NetMask];
            }

            return  ['expected' => PatternType::NetMask, 'actual' => PatternType::Unknown];
        }

        return match (true) {
            (bool) preg_match('/[*?]/', $pattern) => ['actual' => PatternType::Wildcards],
            ($pattern[0] ?? '') === '.' => $this->isDomain(substr($pattern, 1))
                ? ['actual' => PatternType::DottedDomain] : ['expected' => PatternType::DottedDomain, 'actual' => PatternType::Unknown],
            (bool) preg_match('/^[\w-]/', $pattern) => $this->isDomain($pattern)
                ? ['actual' => PatternType::Domain] : ['expected' => PatternType::Domain, 'actual' => PatternType::Unknown],
            default => ['actual' => PatternType::Default],
        };
    }

    private function isDomain(string $pattern): bool
    {
        if ($pattern == 'localhost') {
            return true;
        }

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

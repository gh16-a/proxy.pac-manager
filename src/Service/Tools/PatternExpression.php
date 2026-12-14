<?php

declare(strict_types=1);

namespace App\Service\Tools;

use App\Enum\PatternType;
use App\Service\Contracts\PatternExpressionInterface;
use App\Tools\NetMaskHelper;

final class PatternExpression implements PatternExpressionInterface
{
    protected string $pattern;
    protected PatternType $type;
    protected string $varname;

    public function transform(string $pattern, PatternType $type, string $varname = 'host'): string
    {
        $this->pattern = $pattern;
        $this->type = $type;
        $this->varname = htmlspecialchars($varname, ENT_QUOTES, 'UTF-8');

        return $this->parse();
    }

    protected function parse(): string
    {
        return match (true) {
            $this->type === PatternType::NetMask => $this->netmask($this->pattern),
            $this->type === PatternType::NetCidr => $this->cidr($this->pattern),
            $this->type === PatternType::NetIpv4 => $this->ipv4($this->pattern),
            default => $this->defaults(),
        };
    }

    private function netmask(string $value): string
    {
        [$net, $prefix] = explode('/', $value, 2) + ['', '255.255.255.255'];

        // содержит cidr сети
        $template = sprintf(
            'isInNet(%s, %s, %s)',
            $this->varname,
            json_encode($net, JSON_UNESCAPED_SLASHES),
            json_encode($prefix, JSON_UNESCAPED_SLASHES),
        );

        return $template;
    }

    private function cidr(string $value): string
    {
        [$net, $prefix] = explode('/', $value);

        return $this->netmask($net . '/' . NetMaskHelper::extractFull((int) $prefix));
    }

    private function ipv4(string $value): string
    {
        $template = sprintf(
            '%s == %s',
            $this->varname,
            json_encode($value, JSON_UNESCAPED_SLASHES),
        );

        return $template;
    }

    protected function defaults(): string
    {
        return sprintf(
            match (true) {
                // содержит символы "*?" для поиска
                $this->type === PatternType::Wildcards => 'shExpMatch(%s, %s)',
                // начинается с домена - проверяется точное соответствие
                $this->type === PatternType::Domain => '%s == %s',
                $this->type === PatternType::DottedDomain => 'dnsDomainIs(%s, %s)',
                default => 'dnsDomainIs(%s, %s)',
            },
            $this->varname,
            json_encode($this->pattern, JSON_UNESCAPED_SLASHES),
        );
    }
}

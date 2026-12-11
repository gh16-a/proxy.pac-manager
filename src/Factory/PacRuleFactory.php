<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<PacRule>
 *
 * @method static self new(array<string, mixed> $attributes = [])
 */
final class PacRuleFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return PacRule::class;
    }

    protected function defaults(): array|callable
    {
        return fn(): array => [
            'pattern' => $this->getRandomPattern(),
            'priority' => self::faker()->unique()->numberBetween(0, 10000),
            'proxy' => ProxyServerFactory::new(),
        ];
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(function (PacRule $user): void {});
    }

    public function withProxy(ProxyServer $proxy): self
    {
        return $this->with(['proxy' => $proxy]);
    }

    public function direct(): self
    {
        return $this->with(['proxy' => null]);
    }

    public function ipv4(): static
    {
        return $this->with(fn(): array => [
            'pattern' => self::faker()->ipv4(),
        ]);
    }

    public function wildCardIpv4(): static
    {
        return $this->with(fn(): array => [
            'pattern' => join('.', self::faker()->shuffleArray(
                array_merge(array_slice(explode('.', self::faker()->ipv4()), 1), ['*']),
            )),
        ]);
    }

    public function subnet(): static
    {
        return $this->with(fn(): array => [
            'pattern' => sprintf(
                '%s/%s',
                self::faker()->ipv4(),
                long2ip(($cidr = self::faker()->numberBetween(0, 32)) === 0 ? 0 : (-1 << (32 - $cidr))),
            ),
        ]);
    }

    public function cidr(): static
    {
        return $this->with(fn(): array => [
            'pattern' => self::faker()->ipv4() . '/' . self::faker()->randomElement([8, 16, 24, 32]),
        ]);
    }

    // *.example.com
    public function wildcardSubdomain(): static
    {
        return $this->with(fn(): array => [
            'pattern' => '*.' . self::faker()->unique()->domainName(),
        ]);
    }

    // .example.com
    public function leadingDot(): static
    {
        return $this->with(fn(): array => [
            'pattern' => '.' . self::faker()->unique()->domainName(),
        ]);
    }

    // mask-?.example.com (литеральный символ маски '?')
    public function singleCharMask(): static
    {
        return $this->with(fn(): array => [
            'pattern' => self::faker()->lexify('host-?') . '.' . self::faker()->unique()->domainName(),
        ]);
    }

    private function getRandomPattern(): string
    {
        $parts = [self::faker()->unique()->domainName()];
        $domainLen = rand(0, 2);
        while ($domainLen--) {
            array_unshift($parts, self::faker()->unique()->domainWord());
        }
        $domain = join('.', $parts);

        $pattern = self::faker()->randomElement([
            '',                                 // example.com
            '?.',                               // ?.example.com
            '.',                                // .example.com
            '*.',                               // *.example.com
            self::faker()->bothify('node-?.'),  // https://example.com (или с литеральным '?': 'sub-?.' . $domain)
        ]) . $domain;

        return $pattern;
    }
}

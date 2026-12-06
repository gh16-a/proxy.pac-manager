<?php

namespace App\Factory;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<PacRule>
 */
final class PacRuleFactory extends PersistentObjectFactory
{


    public static function class(): string
    {
        return PacRule::class;
    }

    protected function defaults(): array|callable
    {
        return [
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


    public function ipv4(): static
    {
        return $this->with([
            'pattern' =>  self::faker()->ipv4(),
        ]);
    }

    public function subnet(): static
    {
        return $this->with([
            'pattern' =>  sprintf(
                '%d.%d.%d.0/24',
                self::faker()->numberBetween(1, 223),
                self::faker()->numberBetween(0, 255),
                self::faker()->numberBetween(0, 255)
            ),
        ]);
    }

    public function cidr(): static
    {
        return $this->with([
            'pattern' =>  self::faker()->ipv4() . '/' . self::faker()->randomElement([8, 16, 24, 32]),
        ]);
    }

    // *.example.com
    public function wildcardSubdomain(): static
    {
        return $this->with([
            'pattern' => '*.' . self::faker()->unique()->domainName(),
        ]);
    }

    // .example.com
    public function leadingDot(): static
    {
        return $this->with([
            'pattern' => '.' . self::faker()->unique()->domainName(),
        ]);
    }

    // mask-?.example.com (литеральный символ маски '?')
    public function singleCharMask(): static
    {
        return $this->with([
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

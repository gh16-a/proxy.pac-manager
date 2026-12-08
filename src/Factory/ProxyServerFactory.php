<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\ProxyServer;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<ProxyServer>
 *
 * @method static self new(array<string, mixed> $attributes = [])
 */
final class ProxyServerFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return ProxyServer::class;
    }

    protected function defaults(): array|callable
    {
        return fn(): array => [
            'name' => self::faker()->unique()->safeColorName(),
            'host' => self::faker()->unique()->domainName(),
            'port' => self::faker()->unique()->numberBetween(1000, 4000),
            'scheme' => self::faker()->randomElement([
                'PROXY',
                'HTTP',
                'HTTPS',
                'SOCKS4',
                'SOCKS5',
            ]),
            'comment' => self::faker()->unique()->sentence(4),
        ];
    }

    public function active(): static
    {
        return $this->afterInstantiate(function (ProxyServer $server): void {
            $server->setActive(true);
        });
    }

    public function inactive(): static
    {
        return $this->afterInstantiate(function (ProxyServer $server): void {
            $server->setActive(false);
        });
    }
}

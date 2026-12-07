<?php

namespace App\Factory;

use App\Entity\ProxyServer;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Factory>
 */
final class ProxyServerFactory extends PersistentObjectFactory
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

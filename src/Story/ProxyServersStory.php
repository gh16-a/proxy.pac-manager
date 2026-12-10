<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\ProxyServer;
use App\Factory\PacRuleFactory;
use App\Factory\ProxyServerFactory;
use Zenstruck\Foundry\Story;

final class ProxyServersStory extends Story
{
    public const WITH_RULES = 'rules';
    public const NO_RULES = 'no-rules';
    public const INACTIVE = 'no-active';

    public function build(): void
    {
        $this->addToPool(
            self::INACTIVE,
            ProxyServerFactory::new()->inactive()->createMany(2, static fn(): array => [
                'rules' => PacRuleFactory::new()->many(3),
            ]),
        );

        $this->addToPool(
            self::NO_RULES,
            ProxyServerFactory::createMany(2),
        );

        $this->addToPool(
            self::WITH_RULES,
            ProxyServerFactory::createMany(3, static fn(): array => [
                'rules' => PacRuleFactory::new()->many(7),
            ]),
        );
    }

    public static function getRandomProxyServerWithRules(): ProxyServer
    {
        return self::getRandom(self::WITH_RULES);
    }

    public static function getRandomProxyServerWithEmptyRules(): ProxyServer
    {
        return self::getRandom(self::NO_RULES);
    }

    public static function getRandomInactiveProxyServer(): ProxyServer
    {
        return self::getRandom(self::INACTIVE);
    }
}

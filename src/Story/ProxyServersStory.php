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
        $this->addState(
            self::INACTIVE,
            ProxyServerFactory::new()->inactive()->createMany(2, static fn(): array => [
                'rules' => PacRuleFactory::new()->many(3),
            ]),
        );

        $this->addState(
            self::NO_RULES,
            ProxyServerFactory::createMany(2),
        );

        $this->addState(
            self::WITH_RULES,
            ProxyServerFactory::createMany(3, static fn(): array => [
                'rules' => PacRuleFactory::new()->many(7),
            ]),
        );
    }

    public function getRandomProxyServerWithRules(): ProxyServer
    {
        return $this->getRandom(self::WITH_RULES);
    }

    public function getRandomProxyServerWithEmptyRules(): ProxyServer
    {
        return $this->getRandom(self::NO_RULES);
    }

    public function getRandomInactiveProxyServer(): ProxyServer
    {
        return $this->getRandom(self::INACTIVE);
    }
}

<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\PacRule;
use App\Factory\PacRuleFactory;
use App\Factory\ProxyServerFactory;
use Zenstruck\Foundry\Story;

final class PacRulesStory extends Story
{
    public const POOL = 'rule-pool';
    public const POOL_DIRECT = 'rules-direct';

    public function build(): void
    {
        $first = PacRuleFactory::createOne([
            'proxy' => ProxyServerFactory::new()->active()->createOne(),
        ]);
        $this->addToPool(self::POOL, $first);

        $proxy = ProxyServerFactory::new()->active()->createOne();
        $this->addToPool(self::POOL, PacRuleFactory::new()->ipv4()->createMany(2, [
            'proxy' => $proxy,
        ]));
        // $this->addToPool(self::POOL, PacRuleFactory::new()->subnet()->createMany(2, [
        //     'proxy' => $proxy,
        // ]));
        // $this->addToPool(self::POOL, PacRuleFactory::new()->cidr()->createMany(2, [
        //     'proxy' => $proxy,
        // ]));

        $this->addToPool(self::POOL, PacRuleFactory::createMany(3, [
            'proxy' => ProxyServerFactory::new()->active()->createOne(),
        ]));
        $this->addToPool(self::POOL, PacRuleFactory::createMany(4, [
            'proxy' => ProxyServerFactory::new()->active()->createOne(),
        ]));
        $this->addToPool(self::POOL, PacRuleFactory::createMany(5, [
            'proxy' => ProxyServerFactory::new()->inactive()->createOne(),
        ]));

        $this->addToPool(self::POOL_DIRECT, PacRuleFactory::new()->direct()->many(5));
    }

    public static function getRandomRule(): PacRule
    {
        return self::getRandom(self::POOL);
    }

    public static function getRandomDirectRule(): PacRule
    {
        return self::getRandom(self::POOL_DIRECT);
    }
}

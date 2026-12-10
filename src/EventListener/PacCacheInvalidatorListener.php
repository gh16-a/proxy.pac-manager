<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use App\Service\CachedPacGenerator;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Symfony\Contracts\Cache\CacheInterface;

#[AsEntityListener(event: Events::postPersist, method: 'invalidate', entity: PacRule::class)]
#[AsEntityListener(event: Events::postUpdate, method: 'invalidate', entity: PacRule::class)]
#[AsEntityListener(event: Events::postRemove, method: 'invalidate', entity: PacRule::class)]
#[AsEntityListener(event: Events::postPersist, method: 'invalidate', entity: ProxyServer::class)]
#[AsEntityListener(event: Events::postUpdate, method: 'invalidate', entity: ProxyServer::class)]
#[AsEntityListener(event: Events::postRemove, method: 'invalidate', entity: ProxyServer::class)]
final readonly class PacCacheInvalidatorListener
{
    public function __construct(
        private CacheInterface $cache,
    ) {}

    public function invalidate(): void
    {
        $this->cache->delete(CachedPacGenerator::CACHE_KEY_CONTENT);
        $this->cache->delete(CachedPacGenerator::CACHE_KEY_MODIFIED);
    }
}

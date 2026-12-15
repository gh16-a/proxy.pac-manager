<?php

declare(strict_types=1);

namespace App\Service;

use App\Contracts\PacGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

#[AsDecorator(decorates: PacGenerator::class)]
final readonly class CachedPacGenerator implements PacGeneratorInterface
{
    public const CACHE_KEY_CONTENT = 'pac_file.content';
    public const CACHE_KEY_MODIFIED = 'pac_file.eTag';

    public function __construct(
        private PacGeneratorInterface $inner,
        private CacheInterface $cache,
    ) {}

    public function generate(): string
    {
        return $this->cache->get(self::CACHE_KEY_CONTENT, function (ItemInterface $item): string {
            // Храним долго, сброс произойдёт автоматически при изменении сущностей в БД
            $item->expiresAfter(86400);

            return $this->inner->generate();
        });
    }

    public function eTag(): string
    {
        return $this->cache->get(self::CACHE_KEY_MODIFIED, function (ItemInterface $item): string {
            $item->expiresAfter(86400);

            return $this->inner->eTag();
        });
    }

    public function getVersion(): string
    {
        return $this->inner->getVersion();
    }
}

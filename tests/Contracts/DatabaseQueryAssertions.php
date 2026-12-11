<?php

declare(strict_types=1);

namespace App\Tests\Contracts;

use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Profiler\Profile;

trait DatabaseQueryAssertions
{
    /**
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $files
     * @param array<string, string> $server
     */
    protected function profiledRequest(
        KernelBrowser $client,
        string $method,
        string $uri,
        array $parameters = [],
        array $files = [],
        array $server = [],
        ?string $content = null,
    ): Crawler {
        $client->enableProfiler();

        return $client->request($method, $uri, $parameters, $files, $server, $content);
    }

    protected function getLastQueryCount(KernelBrowser $client): int
    {
        return $this->getDoctrineCollector($client)->getQueryCount();
    }

    /**
     * @return list<string>
     */
    protected function getLastQueries(KernelBrowser $client, ?int $num = null): array
    {
        $queries = array_slice($this->getDoctrineCollector($client)->getQueries()['default'] ?? [], - ($num ?? 0));

        return array_column($queries, 'sql');
    }

    private function getDoctrineCollector(KernelBrowser $client): DoctrineDataCollector
    {
        $profile = $client->getProfile();
        assert($profile instanceof Profile);

        $collector = $profile->getCollector('db');
        assert($collector instanceof DoctrineDataCollector);

        return $collector;
    }
}

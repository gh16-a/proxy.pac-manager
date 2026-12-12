<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PacRule;
use App\Entity\ProxyServer;
use Doctrine\ORM\EntityManagerInterface;

class PacImporter
{
    public function __construct(private EntityManagerInterface $em) {}

    /**
     * @return array{proxiesCreated: int, rulesAdded: int, rulesSkipped: int}
     */
    public function import(PacImportResult $result): array
    {
        $proxiesCreated = 0;
        $rulesAdded = 0;
        $rulesSkipped = 0;

        // индекс существующих прокси host:port => entity
        $existing = [];

        foreach ($this->em->getRepository(ProxyServer::class)->findAll() as $p) {
            $existing[$p->getScheme()->value . '-' . $p->getHost() . ':' . $p->getPort()] = $p;
        }

        // при создании новых прокси
        foreach ($result->proxies as ['host' => $host, 'port' => $port, 'scheme' => $scheme]) {
            $key = $scheme->value . '-' . $host . ':' . $port;

            if (isset($existing[$key])) {
                continue;
            }
            $proxy = new ProxyServer();
            $proxy->setName('imported-' . $host);
            $proxy->setHost($host);
            $proxy->setPort($port);
            $proxy->setScheme($scheme);
            $proxy->setActive(true);
            $this->em->persist($proxy);
            $existing[$key] = $proxy;
            $proxiesCreated++;
        }

        // следующий приоритет после максимума среди существующих правил
        $maxPriority = (int) $this->em->createQueryBuilder()
            ->select('COALESCE(MAX(r.priority), 0)')
            ->from(PacRule::class, 'r')
            ->getQuery()->getSingleScalarResult();

        foreach ($result->rules as ['pattern' => $pattern, 'host' => $host, 'port' => $port, 'scheme' => $scheme]) {
            $proxy = $existing[$scheme->value . '-' . $host . ':' . $port];

            // пропускаем, если такое правило у этого прокси уже есть
            $dup = $this->em->getRepository(PacRule::class)->findOneBy([
                'pattern.value' => $pattern,
                'proxy' => $proxy,
            ]);

            if ($dup !== null) {
                $rulesSkipped++;
                continue;
            }

            $rule = new PacRule();
            $rule->setPattern($pattern);
            $rule->setPriority(++$maxPriority);
            $proxy->addRule($rule);
            $this->em->persist($rule);
            $rulesAdded++;
        }

        $this->em->flush();

        return ['proxiesCreated' => $proxiesCreated, 'rulesAdded' => $rulesAdded, 'rulesSkipped' => $rulesSkipped];
    }
}

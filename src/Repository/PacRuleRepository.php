<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PacRule;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PacRule>
 */
class PacRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PacRule::class);
    }

    /**
     * @return PacRule[]
     */
    public function findAllWithProxyOrderedByPriority(): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('p')
            ->leftJoin('r.proxy', 'p')
            ->orderBy('r.priority', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}

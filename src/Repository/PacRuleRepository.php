<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PacRule;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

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
        return $this->createBaseWithProxyOrderedByPriorityBuilder()
            ->getQuery()
            ->getResult();
    }

    /**
     * @return PacRule[]
     */
    public function findActiveForPacGeneration(): array
    {
        return $this->createBaseWithProxyOrderedByPriorityBuilder()
            ->where('p.active = :active OR r.proxy IS NULL')
            ->setParameter('active', true, ParameterType::BOOLEAN)
            ->getQuery()
            ->getResult();
    }

    private function createBaseWithProxyOrderedByPriorityBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->addSelect('p')
            ->leftJoin('r.proxy', 'p')
            ->orderBy('r.priority', SortDirection::Ascending)
            ->addOrderBy('r.id', SortDirection::Ascending);
    }
}

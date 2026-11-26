<?php

namespace App\Repository;

use App\Entity\RecurringTransaction;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<RecurringTransaction> */
class RecurringTransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RecurringTransaction::class);
    }

    /** @return RecurringTransaction[] */
    public function forUser(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.nextRunAt', 'ASC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return RecurringTransaction[] */
    public function dueForUser(User $user, \DateTimeInterface $date): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->andWhere('r.active = true')
            ->andWhere('r.nextRunAt <= :date')
            ->setParameter('user', $user)
            ->setParameter('date', $date)
            ->orderBy('r.nextRunAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}

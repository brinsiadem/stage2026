<?php

namespace App\Repository;

use App\Entity\Budget;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Budget> */
class BudgetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Budget::class);
    }

    /** @return Budget[] */
    public function forUserMonth(User $user, \DateTimeInterface $month): array
    {
        $monthStart = \DateTimeImmutable::createFromInterface($month)->modify('first day of this month')->setTime(0, 0);

        return $this->createQueryBuilder('b')
            ->andWhere('b.user = :user')
            ->andWhere('b.month = :month')
            ->setParameter('user', $user)
            ->setParameter('month', $monthStart)
            ->orderBy('b.category', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findForCategoryMonth(User $user, string $category, \DateTimeInterface $month): ?Budget
    {
        $monthStart = \DateTimeImmutable::createFromInterface($month)->modify('first day of this month')->setTime(0, 0);

        return $this->createQueryBuilder('b')
            ->andWhere('b.user = :user')
            ->andWhere('b.category = :category')
            ->andWhere('b.month = :month')
            ->setParameter('user', $user)
            ->setParameter('category', $category)
            ->setParameter('month', $monthStart)
            ->getQuery()
            ->getOneOrNullResult();
    }
}

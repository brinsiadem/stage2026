<?php

namespace App\Repository;

use App\Entity\Expense;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Expense> */
class ExpenseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Expense::class);
    }

    public function sumForUser(User $user): float
    {
        return (float) $this->createQueryBuilder('e')
            ->select('COALESCE(SUM(e.amount), 0)')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function sumForUserBetween(User $user, \DateTimeInterface $start, \DateTimeInterface $end): float
    {
        return (float) $this->createQueryBuilder('e')
            ->select('COALESCE(SUM(e.amount), 0)')
            ->andWhere('e.user = :user')
            ->andWhere('e.date >= :start')
            ->andWhere('e.date < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function sumForUserCategoryBetween(User $user, string $category, \DateTimeInterface $start, \DateTimeInterface $end): float
    {
        return (float) $this->createQueryBuilder('e')
            ->select('COALESCE(SUM(e.amount), 0)')
            ->andWhere('e.user = :user')
            ->andWhere('e.category = :category')
            ->andWhere('e.date >= :start')
            ->andWhere('e.date < :end')
            ->setParameter('user', $user)
            ->setParameter('category', $category)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countForUserBetween(User $user, \DateTimeInterface $start, \DateTimeInterface $end): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.user = :user')
            ->andWhere('e.date >= :start')
            ->andWhere('e.date < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return array{min: \DateTimeImmutable|null, max: \DateTimeImmutable|null} */
    public function dateBoundsForUser(User $user): array
    {
        $result = $this->createQueryBuilder('e')
            ->select('MIN(e.date) AS minDate, MAX(e.date) AS maxDate')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleResult();

        return [
            'min' => $this->normalizeDate($result['minDate'] ?? null),
            'max' => $this->normalizeDate($result['maxDate'] ?? null),
        ];
    }

    /** @return array<int, array{category: string, total: string}> */
    public function totalsByCategory(User $user): array
    {
        return $this->createQueryBuilder('e')
            ->select('e.category AS category, SUM(e.amount) AS total')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->groupBy('e.category')
            ->orderBy('total', 'DESC')
            ->getQuery()
            ->getArrayResult();
    }

    /** @return array<int, array{category: string, total: string}> */
    public function totalsByCategoryBetween(User $user, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->createQueryBuilder('e')
            ->select('e.category AS category, SUM(e.amount) AS total')
            ->andWhere('e.user = :user')
            ->andWhere('e.date >= :start')
            ->andWhere('e.date < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('e.category')
            ->orderBy('total', 'DESC')
            ->getQuery()
            ->getArrayResult();
    }

    /** @return Expense[] */
    public function forUser(User $user): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.date', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function queryForUser(User $user): Query
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.date', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->getQuery();
    }

    /**
     * @param array{from?: string|null, to?: string|null, category?: string|null, min?: string|null, max?: string|null} $filters
     */
    public function queryForUserWithFilters(User $user, array $filters): Query
    {
        $builder = $this->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user);

        if (!empty($filters['from'])) {
            $builder
                ->andWhere('e.date >= :from')
                ->setParameter('from', new \DateTimeImmutable($filters['from']));
        }

        if (!empty($filters['to'])) {
            $builder
                ->andWhere('e.date < :to')
                ->setParameter('to', (new \DateTimeImmutable($filters['to']))->modify('+1 day'));
        }

        if (!empty($filters['category'])) {
            $builder
                ->andWhere('e.category = :category')
                ->setParameter('category', $filters['category']);
        }

        if (($filters['min'] ?? '') !== '') {
            $builder
                ->andWhere('e.amount >= :min')
                ->setParameter('min', (float) $filters['min']);
        }

        if (($filters['max'] ?? '') !== '') {
            $builder
                ->andWhere('e.amount <= :max')
                ->setParameter('max', (float) $filters['max']);
        }

        return $builder
            ->orderBy('e.date', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->getQuery();
    }

    /** @return Expense[] */
    public function latestForUser(User $user, int $limit = 8): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.date', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return Expense[] */
    public function latestForUserBetween(User $user, \DateTimeInterface $start, \DateTimeInterface $end, int $limit = 8): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->andWhere('e.date >= :start')
            ->andWhere('e.date < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('e.date', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    private function normalizeDate(mixed $date): ?\DateTimeImmutable
    {
        if ($date instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($date);
        }

        if (is_string($date) && $date !== '') {
            return new \DateTimeImmutable($date);
        }

        return null;
    }
}

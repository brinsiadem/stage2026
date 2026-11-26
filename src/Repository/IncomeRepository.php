<?php

namespace App\Repository;

use App\Entity\Income;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Income> */
class IncomeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Income::class);
    }

    public function sumForUser(User $user): float
    {
        return (float) $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.amount), 0)')
            ->andWhere('i.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function sumForUserBetween(User $user, \DateTimeInterface $start, \DateTimeInterface $end): float
    {
        return (float) $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.amount), 0)')
            ->andWhere('i.user = :user')
            ->andWhere('i.date >= :start')
            ->andWhere('i.date < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countForUserBetween(User $user, \DateTimeInterface $start, \DateTimeInterface $end): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->andWhere('i.user = :user')
            ->andWhere('i.date >= :start')
            ->andWhere('i.date < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return array{min: \DateTimeImmutable|null, max: \DateTimeImmutable|null} */
    public function dateBoundsForUser(User $user): array
    {
        $result = $this->createQueryBuilder('i')
            ->select('MIN(i.date) AS minDate, MAX(i.date) AS maxDate')
            ->andWhere('i.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleResult();

        return [
            'min' => $this->normalizeDate($result['minDate'] ?? null),
            'max' => $this->normalizeDate($result['maxDate'] ?? null),
        ];
    }

    /** @return Income[] */
    public function forUser(User $user): array
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.user = :user')
            ->setParameter('user', $user)
            ->orderBy('i.date', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function queryForUser(User $user): Query
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.user = :user')
            ->setParameter('user', $user)
            ->orderBy('i.date', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->getQuery();
    }

    /**
     * @param array{from?: string|null, to?: string|null, category?: string|null, min?: string|null, max?: string|null} $filters
     */
    public function queryForUserWithFilters(User $user, array $filters): Query
    {
        $builder = $this->createQueryBuilder('i')
            ->andWhere('i.user = :user')
            ->setParameter('user', $user);

        if (!empty($filters['from'])) {
            $builder
                ->andWhere('i.date >= :from')
                ->setParameter('from', new \DateTimeImmutable($filters['from']));
        }

        if (!empty($filters['to'])) {
            $builder
                ->andWhere('i.date < :to')
                ->setParameter('to', (new \DateTimeImmutable($filters['to']))->modify('+1 day'));
        }

        if (!empty($filters['category'])) {
            $builder
                ->andWhere('i.category = :category')
                ->setParameter('category', $filters['category']);
        }

        if (($filters['min'] ?? '') !== '') {
            $builder
                ->andWhere('i.amount >= :min')
                ->setParameter('min', (float) $filters['min']);
        }

        if (($filters['max'] ?? '') !== '') {
            $builder
                ->andWhere('i.amount <= :max')
                ->setParameter('max', (float) $filters['max']);
        }

        return $builder
            ->orderBy('i.date', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->getQuery();
    }

    /** @return Income[] */
    public function latestForUser(User $user, int $limit = 8): array
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.user = :user')
            ->setParameter('user', $user)
            ->orderBy('i.date', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return Income[] */
    public function latestForUserBetween(User $user, \DateTimeInterface $start, \DateTimeInterface $end, int $limit = 8): array
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.user = :user')
            ->andWhere('i.date >= :start')
            ->andWhere('i.date < :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('i.date', 'DESC')
            ->addOrderBy('i.id', 'DESC')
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

<?php

namespace App\Service;

use App\Entity\Expense;
use App\Entity\Income;
use App\Repository\RecurringTransactionRepository;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class RecurringTransactionService
{
    public function __construct(
        private readonly RecurringTransactionRepository $recurringTransactionRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function runDueForUser(User $user, \DateTimeInterface $date): int
    {
        $created = 0;

        foreach ($this->recurringTransactionRepository->dueForUser($user, $date) as $recurring) {
            if ($recurring->getType() === 'income') {
                $transaction = (new Income())
                    ->setUser($user)
                    ->setAmount($recurring->getAmount())
                    ->setCurrency($recurring->getCurrency())
                    ->setCategory((string) $recurring->getCategory())
                    ->setDescription($recurring->getDescription())
                    ->setDate($recurring->getNextRunAt() ?? $date);
            } else {
                $transaction = (new Expense())
                    ->setUser($user)
                    ->setAmount($recurring->getAmount())
                    ->setCurrency($recurring->getCurrency())
                    ->setCategory((string) $recurring->getCategory())
                    ->setDescription($recurring->getDescription())
                    ->setDate($recurring->getNextRunAt() ?? $date);
            }

            $recurring->setNextRunAt($this->nextDate($recurring->getNextRunAt() ?? $date, $recurring->getFrequency()));
            $this->entityManager->persist($transaction);
            ++$created;
        }

        $this->entityManager->flush();

        return $created;
    }

    private function nextDate(\DateTimeInterface $date, string $frequency): \DateTimeInterface
    {
        $immutable = \DateTimeImmutable::createFromInterface($date);

        return match ($frequency) {
            'weekly' => $immutable->modify('+1 week'),
            'yearly' => $immutable->modify('+1 year'),
            default => $immutable->modify('+1 month'),
        };
    }
}

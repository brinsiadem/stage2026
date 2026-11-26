<?php

namespace App\Service;

use App\Entity\Expense;
use App\Entity\Notification;
use App\Repository\BudgetRepository;
use App\Repository\ExpenseRepository;
use Doctrine\ORM\EntityManagerInterface;

class BudgetAlertService
{
    public function __construct(
        private readonly BudgetRepository $budgetRepository,
        private readonly ExpenseRepository $expenseRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TwilioSmsService $smsService,
    ) {
    }

    public function inspectExpense(Expense $expense): ?Notification
    {
        $user = $expense->getUser();
        $date = $expense->getDate();

        if (!$user || !$date || !$expense->getCategory()) {
            return null;
        }

        $budget = $this->budgetRepository->findForCategoryMonth($user, $expense->getCategory(), $date);

        if (!$budget || (float) $budget->getMonthlyLimit() <= 0) {
            return null;
        }

        $start = \DateTimeImmutable::createFromInterface($date)->modify('first day of this month')->setTime(0, 0);
        $end = $start->modify('+1 month');
        $spent = $this->expenseRepository->sumForUserCategoryBetween($user, $expense->getCategory(), $start, $end);
        $ratio = $spent / (float) $budget->getMonthlyLimit();

        if ($ratio < 0.8) {
            return null;
        }

        $level = $ratio >= 1 ? '100%' : '80%';
        $message = sprintf(
            'Alerte budget: %s a depasse %s du budget mensuel (%.2f / %.2f %s).',
            $expense->getCategory(),
            $level,
            $spent,
            (float) $budget->getMonthlyLimit(),
            $budget->getCurrency()
        );

        $notification = (new Notification())
            ->setUser($user)
            ->setType($ratio >= 1 ? 'budget-critical' : 'budget-warning')
            ->setMessage($message);

        $this->entityManager->persist($notification);
        $this->smsService->send($user->getPhoneNumber(), $message);

        return $notification;
    }
}

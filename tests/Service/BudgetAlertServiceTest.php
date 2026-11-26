<?php

namespace App\Tests\Service;

use App\Entity\Budget;
use App\Entity\Expense;
use App\Entity\Notification;
use App\Entity\User;
use App\Repository\BudgetRepository;
use App\Repository\ExpenseRepository;
use App\Service\BudgetAlertService;
use App\Service\TwilioSmsService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class BudgetAlertServiceTest extends TestCase
{
    public function testInspectExpenseCreatesWarningNotificationAfterEightyPercent(): void
    {
        $user = (new User())
            ->setFirstname('Test')
            ->setLastname('User')
            ->setEmail('test@example.com')
            ->setPassword('hashed');
        $expense = (new Expense())
            ->setUser($user)
            ->setCategory('Food')
            ->setAmount('80')
            ->setDate(new \DateTimeImmutable('2026-08-05'));
        $budget = (new Budget())
            ->setUser($user)
            ->setCategory('Food')
            ->setMonthlyLimit('100')
            ->setCurrency('TND')
            ->setMonth(new \DateTimeImmutable('2026-08-01'));

        $budgetRepository = $this->createMock(BudgetRepository::class);
        $budgetRepository
            ->method('findForCategoryMonth')
            ->with($user, 'Food', $expense->getDate())
            ->willReturn($budget);

        $expenseRepository = $this->createMock(ExpenseRepository::class);
        $expenseRepository
            ->method('sumForUserCategoryBetween')
            ->willReturn(80.0);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects(self::once())
            ->method('persist')
            ->with(self::isInstanceOf(Notification::class));

        $smsService = $this->createMock(TwilioSmsService::class);
        $smsService
            ->expects(self::once())
            ->method('send')
            ->with(null, self::stringContains('80%'))
            ->willReturn(false);

        $notification = (new BudgetAlertService($budgetRepository, $expenseRepository, $entityManager, $smsService))
            ->inspectExpense($expense);

        self::assertInstanceOf(Notification::class, $notification);
        self::assertSame('budget-warning', $notification->getType());
        self::assertStringContainsString('Food', $notification->getMessage());
    }
}

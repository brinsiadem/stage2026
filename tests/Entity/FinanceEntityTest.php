<?php

namespace App\Tests\Entity;

use App\Entity\Budget;
use App\Entity\Expense;
use App\Entity\Income;
use PHPUnit\Framework\TestCase;

class FinanceEntityTest extends TestCase
{
    public function testIncomeAndExpenseAmountsAreNormalized(): void
    {
        $income = (new Income())->setAmount('1250.5');
        $expense = (new Expense())->setAmount(99.9);

        self::assertSame('1250.50', $income->getAmount());
        self::assertSame('99.90', $expense->getAmount());
    }

    public function testBudgetMonthIsNormalizedToFirstDay(): void
    {
        $budget = (new Budget())->setMonth(new \DateTimeImmutable('2026-08-21 18:45:00'));

        self::assertSame('2026-08-01 00:00:00', $budget->getMonth()->format('Y-m-d H:i:s'));
    }
}

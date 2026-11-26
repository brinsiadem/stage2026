<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class FinanceRouteTest extends KernelTestCase
{
    public function testNewFinanceRoutesAreRegistered(): void
    {
        self::bootKernel();
        $router = self::getContainer()->get(UrlGeneratorInterface::class);

        self::assertSame('/finance/statistics', $router->generate('app_finance_statistics'));
        self::assertSame('/finance/history/export.csv', $router->generate('app_finance_history_export_csv'));
        self::assertSame('/finance/income/10/edit', $router->generate('app_income_edit', ['id' => 10]));
        self::assertSame('/finance/expense/20/delete', $router->generate('app_expense_delete', ['id' => 20]));
        self::assertSame('/finance/budget/30/edit', $router->generate('app_budget_edit', ['id' => 30]));
        self::assertSame('/finance/budget/30/delete', $router->generate('app_budget_delete', ['id' => 30]));
        self::assertSame('/finance/recurring/40/edit', $router->generate('app_recurring_edit', ['id' => 40]));
        self::assertSame('/finance/recurring/40/delete', $router->generate('app_recurring_delete', ['id' => 40]));
        self::assertSame('/finance/notifications/read-all', $router->generate('app_notifications_read_all'));
    }
}

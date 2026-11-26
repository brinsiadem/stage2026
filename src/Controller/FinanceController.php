<?php

namespace App\Controller;

use App\Entity\Budget;
use App\Entity\Expense;
use App\Entity\Goal;
use App\Entity\Income;
use App\Entity\Notification;
use App\Entity\RecurringTransaction;
use App\Entity\User;
use App\Form\BudgetType;
use App\Form\CsvImportType;
use App\Form\ExpenseType;
use App\Form\GoalType;
use App\Form\IncomeType;
use App\Form\RecurringTransactionType;
use App\Repository\BudgetRepository;
use App\Repository\ExpenseRepository;
use App\Repository\GoalRepository;
use App\Repository\IncomeRepository;
use App\Repository\NotificationRepository;
use App\Repository\RecurringTransactionRepository;
use App\Service\BudgetAlertService;
use App\Service\BudgetRecommendationService;
use App\Service\CsvImportService;
use App\Service\CurrencyConverterService;
use App\Service\GoogleCalendarService;
use App\Service\PdfReportService;
use App\Service\RecurringTransactionService;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/finance')]
class FinanceController extends AbstractController
{
    #[Route('', name: 'app_finance_dashboard')]
    public function dashboard(
        Request $request,
        IncomeRepository $incomeRepository,
        ExpenseRepository $expenseRepository,
        GoalRepository $goalRepository,
        BudgetRepository $budgetRepository,
        RecurringTransactionRepository $recurringTransactionRepository,
        NotificationRepository $notificationRepository,
        BudgetRecommendationService $recommendationService,
        CurrencyConverterService $currencyConverter,
        GoogleCalendarService $calendarService,
    ): Response {
        $user = $this->currentUser();
        $periodMode = $this->periodMode((string) $request->query->get('period', 'month'));
        $chartPeriod = $this->chartPeriodMode((string) $request->query->get('chart_period', 'day'));
        $chartMetric = $this->chartMetric((string) $request->query->get('metric', 'balance'));
        $periodDate = $this->periodDate((string) $request->query->get('date', 'now'));
        $period = $this->periodRange($periodMode, $periodDate);
        $periodStart = $period['start'];
        $periodEnd = $period['end'];
        $periodIncome = $incomeRepository->sumForUserBetween($user, $periodStart, $periodEnd);
        $periodExpense = $expenseRepository->sumForUserBetween($user, $periodStart, $periodEnd);
        $categoryTotals = $expenseRepository->totalsByCategoryBetween($user, $periodStart, $periodEnd);
        $budgets = $budgetRepository->forUserMonth($user, $periodStart);
        $budgetHealth = $this->budgetHealth($budgets, $categoryTotals);
        $incomes = $incomeRepository->latestForUserBetween($user, $periodStart, $periodEnd);
        $expenses = $expenseRepository->latestForUserBetween($user, $periodStart, $periodEnd);
        $recentTransactions = $this->recentTransactions($incomes, $expenses);
        $periodTransactionCount = $incomeRepository->countForUserBetween($user, $periodStart, $periodEnd)
            + $expenseRepository->countForUserBetween($user, $periodStart, $periodEnd);
        $periodSavings = $periodIncome - $periodExpense;
        $trendRange = $this->historyRange($chartPeriod, $periodStart, $periodEnd, $incomeRepository, $expenseRepository, $user);
        $trend = $this->buildTrendData(
            $chartPeriod,
            $trendRange['start'],
            $trendRange['end'],
            $incomeRepository,
            $expenseRepository,
            $user
        );

        $goals = $goalRepository->forUser($user);
        $completedGoals = 0;

        foreach ($goals as $goal) {
            if ($goal->getProgress() >= 100) {
                ++$completedGoals;
            }
        }

        return $this->render('finance/dashboard.html.twig', [
            'totalIncome' => $periodIncome,
            'totalExpense' => $periodExpense,
            'savings' => $periodSavings,
            'periodIncome' => $periodIncome,
            'periodExpense' => $periodExpense,
            'periodSavings' => $periodSavings,
            'periodLabel' => $period['label'],
            'trendLabel' => $trendRange['label'],
            'periodMode' => $periodMode,
            'chartPeriod' => $chartPeriod,
            'chartMetric' => $chartMetric,
            'periodDate' => $period['date'],
            'previousPeriodDate' => $period['previous'],
            'nextPeriodDate' => $period['next'],
            'periodTransactionCount' => $periodTransactionCount,
            'trend' => $trend,
            'categoryTotals' => $categoryTotals,
            'budgets' => $budgets,
            'budgetHealth' => $budgetHealth,
            'incomes' => $incomes,
            'expenses' => $expenses,
            'recentTransactions' => $recentTransactions,
            'goals' => $goals,
            'completedGoals' => $completedGoals,
            'recurringTransactions' => $recurringTransactionRepository->forUser($user),
            'notifications' => $notificationRepository->unreadForUser($user),
            'recommendations' => $recommendationService->generate($periodIncome, $periodExpense, $categoryTotals, $goals, $budgetHealth, $user->getPreferredCurrency()),
            'rates' => $currencyConverter->rates(),
            'calendarService' => $calendarService,
        ]);
    }

    /**
     * @param Income[] $incomes
     * @param Expense[] $expenses
     * @return array<int, array{type: string, id: int|null, amount: string, category: string, description: string, date: \DateTimeInterface|null, modalId: string}>
     */
    private function recentTransactions(array $incomes, array $expenses): array
    {
        $transactions = [];

        foreach ($incomes as $income) {
            $transactions[] = [
                'type' => 'income',
                'id' => $income->getId(),
                'amount' => $income->getAmount(),
                'currency' => $income->getCurrency(),
                'category' => (string) $income->getCategory(),
                'description' => $income->getDescription() ?: 'Revenu sans description',
                'date' => $income->getDate(),
                'modalId' => 'incomeModal' . $income->getId(),
            ];
        }

        foreach ($expenses as $expense) {
            $transactions[] = [
                'type' => 'expense',
                'id' => $expense->getId(),
                'amount' => $expense->getAmount(),
                'currency' => $expense->getCurrency(),
                'category' => (string) $expense->getCategory(),
                'description' => $expense->getDescription() ?: 'Depense sans description',
                'date' => $expense->getDate(),
                'modalId' => 'expenseModal' . $expense->getId(),
            ];
        }

        usort($transactions, static function (array $first, array $second): int {
            $firstDate = $first['date']?->getTimestamp() ?? 0;
            $secondDate = $second['date']?->getTimestamp() ?? 0;

            if ($firstDate === $secondDate) {
                return ($second['id'] ?? 0) <=> ($first['id'] ?? 0);
            }

            return $secondDate <=> $firstDate;
        });

        return array_slice($transactions, 0, 8);
    }

    #[Route('/income/new', name: 'app_income_new')]
    public function newIncome(Request $request, EntityManagerInterface $entityManager): Response
    {
        $income = (new Income())
            ->setUser($this->currentUser())
            ->setCurrency($this->currentUser()->getPreferredCurrency());
        $form = $this->createForm(IncomeType::class, $income, [
            'attr' => ['novalidate' => 'novalidate'],
            'currency' => $this->currentUser()->getPreferredCurrency(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($income);
            $entityManager->flush();

            return $this->redirectToRoute('app_finance_dashboard');
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Ajouter un revenu']);
    }

    #[Route('/income/{id}/edit', name: 'app_income_edit', methods: ['GET', 'POST'])]
    public function editIncome(Income $income, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyIncomeAccessUnlessOwner($income);

        $form = $this->createForm(IncomeType::class, $income, [
            'attr' => ['novalidate' => 'novalidate'],
            'currency' => $income->getCurrency(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Revenu mis a jour avec succes.');

            return $this->redirectToRoute('app_finance_history', ['type' => 'incomes']);
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Modifier un revenu']);
    }

    #[Route('/income/{id}/delete', name: 'app_income_delete', methods: ['POST'])]
    public function deleteIncome(Income $income, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyIncomeAccessUnlessOwner($income);

        if ($this->isCsrfTokenValid('delete_income_' . $income->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($income);
            $entityManager->flush();
            $this->addFlash('success', 'Revenu supprime avec succes.');
        }

        return $this->redirectToRoute('app_finance_history', ['type' => 'incomes']);
    }

    #[Route('/expense/new', name: 'app_expense_new')]
    public function newExpense(Request $request, EntityManagerInterface $entityManager, BudgetAlertService $budgetAlertService): Response
    {
        $expense = (new Expense())
            ->setUser($this->currentUser())
            ->setCurrency($this->currentUser()->getPreferredCurrency());
        $form = $this->createForm(ExpenseType::class, $expense, [
            'attr' => ['novalidate' => 'novalidate'],
            'currency' => $this->currentUser()->getPreferredCurrency(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($expense);
            $entityManager->flush();
            $budgetAlertService->inspectExpense($expense);

            if ($expense->getCategory() === 'Food' && (float) $expense->getAmount() > 250) {
                $notification = (new Notification())
                    ->setUser($this->currentUser())
                    ->setType('budget')
                    ->setMessage('Attention: une depense Food importante vient d etre ajoutee.');
                $entityManager->persist($notification);
            }

            $entityManager->flush();

            return $this->redirectToRoute('app_finance_dashboard');
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Ajouter une depense']);
    }

    #[Route('/expense/{id}/edit', name: 'app_expense_edit', methods: ['GET', 'POST'])]
    public function editExpense(Expense $expense, Request $request, EntityManagerInterface $entityManager, BudgetAlertService $budgetAlertService): Response
    {
        $this->denyExpenseAccessUnlessOwner($expense);

        $form = $this->createForm(ExpenseType::class, $expense, [
            'attr' => ['novalidate' => 'novalidate'],
            'currency' => $expense->getCurrency(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $budgetAlertService->inspectExpense($expense);
            $this->addFlash('success', 'Depense mise a jour avec succes.');

            return $this->redirectToRoute('app_finance_history', ['type' => 'expenses']);
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Modifier une depense']);
    }

    #[Route('/expense/{id}/delete', name: 'app_expense_delete', methods: ['POST'])]
    public function deleteExpense(Expense $expense, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyExpenseAccessUnlessOwner($expense);

        if ($this->isCsrfTokenValid('delete_expense_' . $expense->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($expense);
            $entityManager->flush();
            $this->addFlash('success', 'Depense supprimee avec succes.');
        }

        return $this->redirectToRoute('app_finance_history', ['type' => 'expenses']);
    }

    #[Route('/budget/new', name: 'app_budget_new')]
    public function newBudget(Request $request, EntityManagerInterface $entityManager): Response
    {
        $budget = (new Budget())
            ->setUser($this->currentUser())
            ->setCurrency($this->currentUser()->getPreferredCurrency());
        $form = $this->createForm(BudgetType::class, $budget, [
            'attr' => ['novalidate' => 'novalidate'],
            'currency' => $this->currentUser()->getPreferredCurrency(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($budget);
            $entityManager->flush();

            $this->addFlash('success', 'Budget mensuel enregistre.');

            return $this->redirectToRoute('app_finance_dashboard');
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Ajouter un budget']);
    }

    #[Route('/budget/{id}/edit', name: 'app_budget_edit', methods: ['GET', 'POST'])]
    public function editBudget(Budget $budget, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyBudgetAccessUnlessOwner($budget);

        $form = $this->createForm(BudgetType::class, $budget, [
            'attr' => ['novalidate' => 'novalidate'],
            'currency' => $this->currentUser()->getPreferredCurrency(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Budget mensuel mis a jour avec succes.');

            return $this->redirectToRoute('app_finance_dashboard', [
                'period' => 'month',
                'date' => $budget->getMonth()->format('Y-m-d'),
            ]);
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Modifier un budget']);
    }

    #[Route('/budget/{id}/delete', name: 'app_budget_delete', methods: ['POST'])]
    public function deleteBudget(Budget $budget, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyBudgetAccessUnlessOwner($budget);
        $month = $budget->getMonth();

        if ($this->isCsrfTokenValid('delete_budget_' . $budget->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($budget);
            $entityManager->flush();
            $this->addFlash('success', 'Budget mensuel supprime avec succes.');
        }

        return $this->redirectToRoute('app_finance_dashboard', [
            'period' => 'month',
            'date' => $month->format('Y-m-d'),
        ]);
    }

    #[Route('/recurring/new', name: 'app_recurring_new')]
    public function newRecurring(Request $request, EntityManagerInterface $entityManager): Response
    {
        $recurring = (new RecurringTransaction())
            ->setUser($this->currentUser())
            ->setCurrency($this->currentUser()->getPreferredCurrency());
        $form = $this->createForm(RecurringTransactionType::class, $recurring, [
            'attr' => ['novalidate' => 'novalidate'],
            'currency' => $this->currentUser()->getPreferredCurrency(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($recurring);
            $entityManager->flush();

            $this->addFlash('success', 'Transaction recurrente creee.');

            return $this->redirectToRoute('app_finance_dashboard');
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Ajouter une recurrence']);
    }

    #[Route('/recurring/{id}/edit', name: 'app_recurring_edit', methods: ['GET', 'POST'])]
    public function editRecurring(RecurringTransaction $recurring, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyRecurringAccessUnlessOwner($recurring);

        $form = $this->createForm(RecurringTransactionType::class, $recurring, [
            'attr' => ['novalidate' => 'novalidate'],
            'currency' => $this->currentUser()->getPreferredCurrency(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Transaction recurrente mise a jour avec succes.');

            return $this->redirectToRoute('app_finance_dashboard');
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Modifier une recurrence']);
    }

    #[Route('/recurring/{id}/delete', name: 'app_recurring_delete', methods: ['POST'])]
    public function deleteRecurring(RecurringTransaction $recurring, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyRecurringAccessUnlessOwner($recurring);

        if ($this->isCsrfTokenValid('delete_recurring_' . $recurring->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($recurring);
            $entityManager->flush();
            $this->addFlash('success', 'Transaction recurrente supprimee avec succes.');
        }

        return $this->redirectToRoute('app_finance_dashboard');
    }

    #[Route('/recurring/run', name: 'app_recurring_run', methods: ['POST'])]
    public function runRecurring(Request $request, RecurringTransactionService $recurringTransactionService): Response
    {
        if ($this->isCsrfTokenValid('run_recurring', (string) $request->request->get('_token'))) {
            $created = $recurringTransactionService->runDueForUser($this->currentUser(), new \DateTimeImmutable());
            $this->addFlash('success', sprintf('%d transaction(s) recurrente(s) generee(s).', $created));
        }

        return $this->redirectToRoute('app_finance_dashboard');
    }

    #[Route('/import/csv', name: 'app_finance_import_csv')]
    public function importCsv(Request $request, CsvImportService $csvImportService): Response
    {
        $form = $this->createForm(CsvImportType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $result = $csvImportService->import(
                $form->get('file')->getData(),
                $this->currentUser(),
                (string) $form->get('type')->getData()
            );
            $this->addFlash('success', sprintf('%d transaction(s) importee(s), %d ligne(s) ignoree(s).', $result['created'], $result['skipped']));

            return $this->redirectToRoute('app_finance_dashboard');
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Importer un CSV']);
    }

    #[Route('/report/pdf', name: 'app_finance_report_pdf')]
    public function reportPdf(
        Request $request,
        IncomeRepository $incomeRepository,
        ExpenseRepository $expenseRepository,
        GoalRepository $goalRepository,
        BudgetRepository $budgetRepository,
        PdfReportService $pdfReportService,
    ): Response {
        $user = $this->currentUser();
        $periodDate = $this->periodDate((string) $request->query->get('date', 'now'));
        $period = $this->periodRange('month', $periodDate);
        $categoryTotals = $expenseRepository->totalsByCategoryBetween($user, $period['start'], $period['end']);
        $income = $incomeRepository->sumForUserBetween($user, $period['start'], $period['end']);
        $expense = $expenseRepository->sumForUserBetween($user, $period['start'], $period['end']);
        $pdf = $pdfReportService->renderMonthlyReport([
            'user' => $user,
            'period' => $period,
            'income' => $income,
            'expense' => $expense,
            'savings' => $income - $expense,
            'categoryTotals' => $categoryTotals,
            'goals' => $goalRepository->forUser($user),
            'budgetHealth' => $this->budgetHealth($budgetRepository->forUserMonth($user, $period['start']), $categoryTotals),
        ]);

        $filenamePeriod = str_replace('/', '-', $period['label']);

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ResponseHeaderBag::DISPOSITION_ATTACHMENT . '; filename="smartfinance-' . $filenamePeriod . '.pdf"',
        ]);
    }

    #[Route('/history', name: 'app_finance_history')]
    public function history(
        Request $request,
        IncomeRepository $incomeRepository,
        ExpenseRepository $expenseRepository,
        PaginatorInterface $paginator,
    ): Response {
        $user = $this->currentUser();
        $type = (string) $request->query->get('type', 'expenses');
        $type = $type === 'incomes' ? 'incomes' : 'expenses';
        $filters = $this->historyFilters($request);
        $query = $type === 'incomes'
            ? $incomeRepository->queryForUserWithFilters($user, $filters)
            : $expenseRepository->queryForUserWithFilters($user, $filters);
        $pagination = $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 12);

        return $this->render('finance/history.html.twig', [
            'pagination' => $pagination,
            'type' => $type,
            'filters' => $filters,
            'categories' => $this->historyCategories($type),
        ]);
    }

    #[Route('/history/export.csv', name: 'app_finance_history_export_csv')]
    public function exportCsv(
        Request $request,
        IncomeRepository $incomeRepository,
        ExpenseRepository $expenseRepository,
    ): Response {
        $user = $this->currentUser();
        $type = (string) $request->query->get('type', 'expenses');
        $type = $type === 'incomes' ? 'incomes' : 'expenses';
        $filters = $this->historyFilters($request);
        $rows = ($type === 'incomes'
            ? $incomeRepository->queryForUserWithFilters($user, $filters)
            : $expenseRepository->queryForUserWithFilters($user, $filters)
        )->getResult();

        $response = new StreamedResponse(function () use ($rows, $type): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['type', 'date', 'category', 'description', 'amount', 'currency']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $type === 'incomes' ? 'income' : 'expense',
                    $row->getDate()?->format('Y-m-d') ?? '',
                    $row->getCategory(),
                    $row->getDescription(),
                    $row->getAmount(),
                    $row->getCurrency(),
                ]);
            }
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="smartfinance-' . $type . '.csv"');

        return $response;
    }

    #[Route('/statistics', name: 'app_finance_statistics')]
    public function statistics(
        IncomeRepository $incomeRepository,
        ExpenseRepository $expenseRepository,
        GoalRepository $goalRepository,
        BudgetRepository $budgetRepository,
    ): Response {
        $user = $this->currentUser();
        $yearStart = (new \DateTimeImmutable('first day of january this year'))->setTime(0, 0);
        $yearEnd = $yearStart->modify('+1 year');
        $monthStart = (new \DateTimeImmutable('first day of this month'))->setTime(0, 0);
        $monthEnd = $monthStart->modify('+1 month');
        $yearTrend = $this->buildTrendData('month', $yearStart, $yearEnd, $incomeRepository, $expenseRepository, $user);
        $categoryTotals = $expenseRepository->totalsByCategoryBetween($user, $yearStart, $yearEnd);
        $yearIncome = array_sum($yearTrend['incomeValues']);
        $yearExpense = array_sum($yearTrend['expenseValues']);
        $bestMonthIndex = 0;

        foreach ($yearTrend['balanceValues'] as $index => $value) {
            if ($value > ($yearTrend['balanceValues'][$bestMonthIndex] ?? 0)) {
                $bestMonthIndex = $index;
            }
        }

        return $this->render('finance/statistics.html.twig', [
            'yearLabel' => $yearStart->format('Y'),
            'yearTrend' => $yearTrend,
            'categoryTotals' => $categoryTotals,
            'yearIncome' => $yearIncome,
            'yearExpense' => $yearExpense,
            'yearSavings' => $yearIncome - $yearExpense,
            'monthIncome' => $incomeRepository->sumForUserBetween($user, $monthStart, $monthEnd),
            'monthExpense' => $expenseRepository->sumForUserBetween($user, $monthStart, $monthEnd),
            'goals' => $goalRepository->forUser($user),
            'budgetHealth' => $this->budgetHealth($budgetRepository->forUserMonth($user, $monthStart), $expenseRepository->totalsByCategoryBetween($user, $monthStart, $monthEnd)),
            'bestMonth' => $yearTrend['fullLabels'][$bestMonthIndex] ?? '-',
        ]);
    }

    #[Route('/notification/{id}/read', name: 'app_notification_read', methods: ['POST'])]
    public function readNotification(Notification $notification, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyNotificationAccessUnlessOwner($notification);

        if ($this->isCsrfTokenValid('read_notification_' . $notification->getId(), (string) $request->request->get('_token'))) {
            $notification->setIsRead(true);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_finance_dashboard');
    }

    #[Route('/notifications/read-all', name: 'app_notifications_read_all', methods: ['POST'])]
    public function readAllNotifications(Request $request, NotificationRepository $notificationRepository, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('read_all_notifications', (string) $request->request->get('_token'))) {
            foreach ($notificationRepository->unreadForUser($this->currentUser()) as $notification) {
                $notification->setIsRead(true);
            }

            $entityManager->flush();
            $this->addFlash('success', 'Notifications marquees comme lues.');
        }

        return $this->redirectToRoute('app_finance_dashboard');
    }

    #[Route('/goal/new', name: 'app_goal_new')]
    public function newGoal(Request $request, EntityManagerInterface $entityManager): Response
    {
        $goal = (new Goal())->setUser($this->currentUser());
        $form = $this->createForm(GoalType::class, $goal, [
            'attr' => ['novalidate' => 'novalidate'],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($goal);
            $entityManager->flush();

            return $this->redirectToRoute('app_finance_dashboard');
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Ajouter un objectif']);
    }

    #[Route('/goal/{id}/edit', name: 'app_goal_edit', methods: ['GET', 'POST'])]
    public function editGoal(Goal $goal, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyGoalAccessUnlessOwner($goal);

        $form = $this->createForm(GoalType::class, $goal, [
            'attr' => ['novalidate' => 'novalidate'],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Objectif mis a jour avec succes.');

            return $this->redirectToRoute('app_finance_dashboard');
        }

        return $this->render('finance/form.html.twig', ['form' => $form, 'title' => 'Modifier un objectif']);
    }

    #[Route('/goal/{id}/delete', name: 'app_goal_delete', methods: ['POST'])]
    public function deleteGoal(Goal $goal, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyGoalAccessUnlessOwner($goal);

        if ($this->isCsrfTokenValid('delete_goal_' . $goal->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($goal);
            $entityManager->flush();

            $this->addFlash('success', 'Objectif supprime avec succes.');
        }

        return $this->redirectToRoute('app_finance_dashboard');
    }

    private function currentUser(): User
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function denyGoalAccessUnlessOwner(Goal $goal): void
    {
        if ($goal->getUser() !== $this->currentUser()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function denyIncomeAccessUnlessOwner(Income $income): void
    {
        if ($income->getUser() !== $this->currentUser()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function denyExpenseAccessUnlessOwner(Expense $expense): void
    {
        if ($expense->getUser() !== $this->currentUser()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function denyBudgetAccessUnlessOwner(Budget $budget): void
    {
        if ($budget->getUser() !== $this->currentUser()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function denyRecurringAccessUnlessOwner(RecurringTransaction $recurring): void
    {
        if ($recurring->getUser() !== $this->currentUser()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function denyNotificationAccessUnlessOwner(Notification $notification): void
    {
        if ($notification->getUser() !== $this->currentUser()) {
            throw $this->createAccessDeniedException();
        }
    }

    /**
     * @return array{from: string, to: string, category: string, min: string, max: string}
     */
    private function historyFilters(Request $request): array
    {
        $filters = [
            'from' => trim((string) $request->query->get('from', '')),
            'to' => trim((string) $request->query->get('to', '')),
            'category' => trim((string) $request->query->get('category', '')),
            'min' => str_replace([' ', ','], ['', '.'], trim((string) $request->query->get('min', ''))),
            'max' => str_replace([' ', ','], ['', '.'], trim((string) $request->query->get('max', ''))),
        ];

        foreach (['from', 'to'] as $dateKey) {
            if ($filters[$dateKey] !== '' && \DateTimeImmutable::createFromFormat('Y-m-d', $filters[$dateKey]) === false) {
                $filters[$dateKey] = '';
            }
        }

        foreach (['min', 'max'] as $amountKey) {
            if ($filters[$amountKey] !== '' && !is_numeric($filters[$amountKey])) {
                $filters[$amountKey] = '';
            }
        }

        return $filters;
    }

    /** @return array<string, string> */
    private function historyCategories(string $type): array
    {
        if ($type === 'incomes') {
            return [
                'Salaire' => 'Salary',
                'Freelance' => 'Freelance',
                'Investissement' => 'Investment',
                'Autre' => 'Other',
            ];
        }

        return [
            'Alimentation' => 'Food',
            'Transport' => 'Transport',
            'Achats' => 'Shopping',
            'Sante' => 'Health',
            'Factures' => 'Bills',
            'Education' => 'Education',
            'Loisirs' => 'Entertainment',
        ];
    }

    /**
     * @param Budget[] $budgets
     * @param array<int, array{category: string, total: string}> $categoryTotals
     * @return array<int, array{id: int|null, category: string, spent: float, limit: float, ratio: float, status: string, currency: string}>
     */
    private function budgetHealth(array $budgets, array $categoryTotals): array
    {
        $spentByCategory = [];

        foreach ($categoryTotals as $row) {
            $spentByCategory[$row['category']] = (float) $row['total'];
        }

        return array_map(static function (Budget $budget) use ($spentByCategory): array {
            $spent = $spentByCategory[(string) $budget->getCategory()] ?? 0.0;
            $limit = (float) $budget->getMonthlyLimit();
            $ratio = $limit > 0 ? $spent / $limit : 0.0;

            return [
                'category' => (string) $budget->getCategory(),
                'id' => $budget->getId(),
                'spent' => $spent,
                'limit' => $limit,
                'ratio' => $ratio,
                'status' => $ratio >= 1 ? 'critical' : ($ratio >= 0.8 ? 'warning' : 'healthy'),
                'currency' => $budget->getCurrency(),
            ];
        }, $budgets);
    }

    private function periodMode(string $mode): string
    {
        return in_array($mode, ['month', 'year'], true) ? $mode : 'month';
    }

    private function chartPeriodMode(string $mode): string
    {
        return in_array($mode, ['day', 'month', 'year'], true) ? $mode : 'day';
    }

    private function chartMetric(string $metric): string
    {
        return in_array($metric, ['balance', 'income', 'expense', 'comparison'], true) ? $metric : 'balance';
    }

    private function periodDate(string $date): \DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable($date);
        } catch (\Exception) {
            return new \DateTimeImmutable();
        }
    }

    /**
     * @return array{start: \DateTimeImmutable, end: \DateTimeImmutable, label: string, date: string, previous: string, next: string}
     */
    private function periodRange(string $mode, \DateTimeImmutable $date): array
    {
        if ($mode === 'month') {
            $start = $date->modify('first day of this month')->setTime(0, 0);
            $end = $start->modify('+1 month');

            return [
                'start' => $start,
                'end' => $end,
                'label' => $start->format('m/Y'),
                'date' => $start->format('Y-m-d'),
                'previous' => $start->modify('-1 month')->format('Y-m-d'),
                'next' => $start->modify('+1 month')->format('Y-m-d'),
            ];
        }

        $start = $date->setDate((int) $date->format('Y'), 1, 1)->setTime(0, 0);
        $end = $start->modify('+1 year');

        return [
            'start' => $start,
            'end' => $end,
            'label' => $start->format('Y'),
            'date' => $start->format('Y-m-d'),
            'previous' => $start->modify('-1 year')->format('Y-m-d'),
            'next' => $start->modify('+1 year')->format('Y-m-d'),
        ];
    }

    /**
     * @return array{start: \DateTimeImmutable, end: \DateTimeImmutable, label: string}
     */
    private function historyRange(
        string $mode,
        \DateTimeImmutable $fallbackStart,
        \DateTimeImmutable $fallbackEnd,
        IncomeRepository $incomeRepository,
        ExpenseRepository $expenseRepository,
        User $user,
    ): array {
        $incomeBounds = $incomeRepository->dateBoundsForUser($user);
        $expenseBounds = $expenseRepository->dateBoundsForUser($user);
        $starts = array_filter([$incomeBounds['min'], $expenseBounds['min']]);
        $ends = array_filter([$incomeBounds['max'], $expenseBounds['max']]);
        $registrationDate = $user->getCreatedAt()->setTime(0, 0);

        if ($starts === [] || $ends === []) {
            if ($mode === 'day') {
                $start = $registrationDate;
                $minimumEnd = $start->modify('+1 day');
            } elseif ($mode === 'year') {
                $start = $registrationDate->setDate((int) $registrationDate->format('Y'), 1, 1)->setTime(0, 0);
                $minimumEnd = $start->modify('+1 year');
            } else {
                $start = $registrationDate->modify('first day of this month')->setTime(0, 0);
                $minimumEnd = $start->modify('+1 month');
            }

            $end = max($fallbackEnd, $minimumEnd);

            return [
                'start' => $start,
                'end' => $end,
                'label' => 'Historique',
            ];
        }

        $minDate = array_reduce(
            $starts,
            static fn (?\DateTimeImmutable $carry, \DateTimeImmutable $date): \DateTimeImmutable => $carry === null || $date < $carry ? $date : $carry
        );
        $maxDate = array_reduce(
            $ends,
            static fn (?\DateTimeImmutable $carry, \DateTimeImmutable $date): \DateTimeImmutable => $carry === null || $date > $carry ? $date : $carry
        );

        if ($mode === 'day') {
            $minimumStart = $maxDate->modify('-6 months')->modify('first day of this month')->setTime(0, 0);
            $start = $minDate < $minimumStart ? $minDate->setTime(0, 0) : $minimumStart;
            $start = $start < $registrationDate ? $registrationDate : $start;
            $end = max($maxDate->setTime(0, 0)->modify('+1 day'), $start->modify('+1 day'));
        } elseif ($mode === 'year') {
            $registrationYear = $registrationDate->setDate((int) $registrationDate->format('Y'), 1, 1)->setTime(0, 0);
            $start = $registrationYear;
            $end = max($maxDate->setDate((int) $maxDate->format('Y') + 1, 1, 1)->setTime(0, 0), $start->modify('+1 year'));
        } else {
            $minimumStart = $maxDate->modify('-11 months')->modify('first day of this month')->setTime(0, 0);
            $naturalStart = $minDate->modify('first day of this month')->setTime(0, 0);
            $start = $naturalStart < $minimumStart ? $naturalStart : $minimumStart;
            $registrationMonth = $registrationDate->modify('first day of this month')->setTime(0, 0);
            $start = $start < $registrationMonth ? $registrationMonth : $start;
            $end = max($maxDate->modify('first day of this month')->setTime(0, 0)->modify('+1 month'), $start->modify('+1 month'));
        }

        return [
            'start' => $start,
            'end' => $end,
            'label' => 'Historique complet',
        ];
    }

    /**
     * @return array{labels: string[], fullLabels: string[], incomeValues: float[], expenseValues: float[], balanceValues: float[], incomePoints: string, expensePoints: string, balancePoints: string, incomeAreaPoints: string, expenseAreaPoints: string, balanceAreaPoints: string, incomeLast: array{value: float, label: string, x: float, y: float}, expenseLast: array{value: float, label: string, x: float, y: float}, balanceLast: array{value: float, label: string, x: float, y: float}, max: float, stepped: bool}
     */
    private function buildTrendData(
        string $mode,
        \DateTimeImmutable $periodStart,
        \DateTimeImmutable $periodEnd,
        IncomeRepository $incomeRepository,
        ExpenseRepository $expenseRepository,
        User $user,
    ): array {
        $buckets = [];

        if ($mode === 'day') {
            $cursor = $periodStart;

            while ($cursor < $periodEnd) {
                $buckets[] = [$cursor, $cursor->modify('+1 day'), $cursor->format('d/m/Y')];
                $cursor = $cursor->modify('+1 day');
            }
        } elseif ($mode === 'year') {
            $cursor = $periodStart;

            while ($cursor < $periodEnd) {
                $buckets[] = [$cursor, $cursor->modify('+1 year'), $cursor->format('Y')];
                $cursor = $cursor->modify('+1 year');
            }
        } else {
            $cursor = $periodStart;

            while ($cursor < $periodEnd) {
                $buckets[] = [$cursor, $cursor->modify('+1 month'), $cursor->format('m/Y')];
                $cursor = $cursor->modify('+1 month');
            }
        }

        $incomeValues = [];
        $expenseValues = [];
        $balanceValues = [];
        $labels = [];
        $max = 0.0;
        $runningBalance = 0.0;

        foreach ($buckets as [$start, $end, $label]) {
            $income = $incomeRepository->sumForUserBetween($user, $start, $end);
            $expense = $expenseRepository->sumForUserBetween($user, $start, $end);
            $runningBalance += $income - $expense;
            $balance = max(0.0, $runningBalance);
            $incomeValues[] = $income;
            $expenseValues[] = $expense;
            $balanceValues[] = $balance;
            $labels[] = $label;
            $max = max($max, $income, $expense, $balance);
        }

        $max = max($max, 1.0);
        $stepped = $mode === 'day';
        $incomePoints = $this->chartPoints($incomeValues, $max, $stepped);
        $expensePoints = $this->chartPoints($expenseValues, $max, $stepped);
        $balancePoints = $this->chartPoints($balanceValues, $max, $stepped);

        return [
            'labels' => $this->chartAxisLabels($labels),
            'fullLabels' => $labels,
            'incomeValues' => $incomeValues,
            'expenseValues' => $expenseValues,
            'balanceValues' => $balanceValues,
            'incomePoints' => $incomePoints,
            'expensePoints' => $expensePoints,
            'balancePoints' => $balancePoints,
            'incomeAreaPoints' => $this->chartAreaPoints($incomePoints),
            'expenseAreaPoints' => $this->chartAreaPoints($expensePoints),
            'balanceAreaPoints' => $this->chartAreaPoints($balancePoints),
            'incomeLast' => $this->chartLastPoint($incomeValues, $labels, $max),
            'expenseLast' => $this->chartLastPoint($expenseValues, $labels, $max),
            'balanceLast' => $this->chartLastPoint($balanceValues, $labels, $max),
            'max' => $max,
            'stepped' => $stepped,
        ];
    }

    /**
     * @param float[] $values
     */
    private function chartPoints(array $values, float $max, bool $stepped = false): string
    {
        $count = count($values);

        if ($count === 0) {
            return '';
        }

        $values = [0.0, ...$values, 0.0];
        $count = count($values);

        if ($count === 1) {
            $y = 100 - (($values[0] / $max) * 88);

            return sprintf('0,%.2F 100,%.2F', $y, $y);
        }

        $points = [];

        foreach ($values as $index => $value) {
            $x = ($index / ($count - 1)) * 100;
            $y = 100 - (($value / $max) * 88);

            if ($stepped && $index > 0) {
                $previousY = 100 - (($values[$index - 1] / $max) * 88);
                $points[] = sprintf('%.2F,%.2F', $x, $previousY);
            }

            $points[] = sprintf('%.2F,%.2F', $x, $y);
        }

        return implode(' ', $points);
    }

    private function chartAreaPoints(string $linePoints): string
    {
        if ($linePoints === '') {
            return '';
        }

        return '0,100 ' . $linePoints . ' 100,100';
    }

    /**
     * @param float[] $values
     * @param string[] $labels
     * @return array{value: float, label: string, x: float, y: float}
     */
    private function chartLastPoint(array $values, array $labels, float $max): array
    {
        $count = count($values);

        if ($count === 0) {
            return ['value' => 0.0, 'label' => '', 'x' => 0.0, 'y' => 100.0];
        }

        $value = $values[$count - 1];
        $x = ($count / ($count + 1)) * 100;
        $y = 100 - (($value / $max) * 88);

        return [
            'value' => $value,
            'label' => $labels[$count - 1] ?? '',
            'x' => $x,
            'y' => $y,
        ];
    }

    /**
     * @param string[] $labels
     * @return string[]
     */
    private function chartAxisLabels(array $labels): array
    {
        $count = count($labels);

        if ($count <= 4) {
            return $labels;
        }

        return [
            $labels[0],
            $labels[(int) floor(($count - 1) / 2)],
            $labels[$count - 1],
        ];
    }
}

<?php

namespace App\Command;

use App\Entity\Notification;
use App\Repository\ExpenseRepository;
use App\Repository\IncomeRepository;
use App\Repository\UserRepository;
use App\Service\BudgetRecommendationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:finance:analyze', description: 'Analyze user financial habits and create advice notifications.')]
class AnalyzeFinancialHabitsCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly IncomeRepository $incomeRepository,
        private readonly ExpenseRepository $expenseRepository,
        private readonly BudgetRecommendationService $recommendationService,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $users = $this->userRepository->findAll();

        foreach ($users as $user) {
            $totalIncome = $this->incomeRepository->sumForUser($user);
            $totalExpense = $this->expenseRepository->sumForUser($user);
            $categoryTotals = $this->expenseRepository->totalsByCategory($user);

            foreach ($this->recommendationService->generate($totalIncome, $totalExpense, $categoryTotals) as $message) {
                $notification = (new Notification())
                    ->setUser($user)
                    ->setType('advice')
                    ->setMessage($message);
                $this->entityManager->persist($notification);
            }
        }

        $this->entityManager->flush();
        $io->success(sprintf('%d utilisateur(s) analyses.', count($users)));

        return Command::SUCCESS;
    }
}

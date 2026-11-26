<?php

namespace App\Controller;

use App\Entity\Budget;
use App\Entity\Expense;
use App\Entity\Income;
use App\Entity\RecurringTransaction;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin')]
class AdminController extends AbstractController
{
    #[Route('', name: 'app_admin_dashboard')]
    public function dashboard(EntityManagerInterface $entityManager): Response
    {
        $userCount = $entityManager->getRepository(User::class)->count([]);
        $userList = $entityManager->getRepository(User::class)->findBy([], ['createdAt' => 'DESC']);
        $totalIncomes = $entityManager->getRepository(Income::class)->count([]);
        $totalExpenses = $entityManager->getRepository(Expense::class)->count([]);
        $totalBudgets = $entityManager->getRepository(Budget::class)->count([]);
        $totalRecurring = $entityManager->getRepository(RecurringTransaction::class)->count([]);
        $incomeVolume = (float) $entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(i.amount), 0)')
            ->from(Income::class, 'i')
            ->getQuery()
            ->getSingleScalarResult();
        $expenseVolume = (float) $entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(e.amount), 0)')
            ->from(Expense::class, 'e')
            ->getQuery()
            ->getSingleScalarResult();
        $averageExpense = $entityManager->createQueryBuilder()
            ->select('AVG(e.amount)')
            ->from(Expense::class, 'e')
            ->getQuery()
            ->getSingleScalarResult();
        $popularCategories = $entityManager->createQueryBuilder()
            ->select('e.category, COUNT(e.id) AS total')
            ->from(Expense::class, 'e')
            ->groupBy('e.category')
            ->orderBy('total', 'DESC')
            ->setMaxResults(5)
            ->getQuery()
            ->getArrayResult();

        return $this->render('admin/dashboard.html.twig', [
            'users' => $userCount,
            'userList' => $userList,
            'totalIncomes' => $totalIncomes,
            'totalExpenses' => $totalExpenses,
            'totalBudgets' => $totalBudgets,
            'totalRecurring' => $totalRecurring,
            'incomeVolume' => $incomeVolume,
            'expenseVolume' => $expenseVolume,
            'globalSavings' => $incomeVolume - $expenseVolume,
            'averageExpense' => $averageExpense ? (float) $averageExpense : 0,
            'popularCategories' => $popularCategories,
        ]);
    }

    #[Route('/users/{id}/ban', name: 'app_admin_user_ban', methods: ['POST'])]
    public function banUser(User $user, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCurrentUser($user)) {
            $this->addFlash('danger', 'Vous ne pouvez pas bloquer votre propre compte admin.');

            return $this->redirectToRoute('app_admin_dashboard');
        }

        if ($this->isCsrfTokenValid('ban_user_' . $user->getId(), (string) $request->request->get('_token'))) {
            $until = (string) $request->request->get('banned_until');

            try {
                $bannedUntil = new \DateTimeImmutable($until);

                if ($bannedUntil <= new \DateTimeImmutable()) {
                    $this->addFlash('danger', 'Choisissez une date de fin dans le futur.');
                } else {
                    $user->setBannedUntil($bannedUntil);
                    $entityManager->flush();
                    $this->addFlash('success', 'Utilisateur bloque temporairement.');
                }
            } catch (\Exception) {
                $this->addFlash('danger', 'Date de ban invalide.');
            }
        }

        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/users/{id}/unban', name: 'app_admin_user_unban', methods: ['POST'])]
    public function unbanUser(User $user, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('unban_user_' . $user->getId(), (string) $request->request->get('_token'))) {
            $user->setBannedUntil(null);
            $entityManager->flush();
            $this->addFlash('success', 'Ban utilisateur retire.');
        }

        return $this->redirectToRoute('app_admin_dashboard');
    }

    #[Route('/users/{id}/delete', name: 'app_admin_user_delete', methods: ['POST'])]
    public function deleteUser(User $user, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCurrentUser($user)) {
            $this->addFlash('danger', 'Vous ne pouvez pas supprimer votre propre compte admin.');

            return $this->redirectToRoute('app_admin_dashboard');
        }

        if ($this->isCsrfTokenValid('delete_user_' . $user->getId(), (string) $request->request->get('_token'))) {
            foreach ($user->getIncomes() as $income) {
                $entityManager->remove($income);
            }
            foreach ($user->getExpenses() as $expense) {
                $entityManager->remove($expense);
            }
            foreach ($user->getGoals() as $goal) {
                $entityManager->remove($goal);
            }
            foreach ($user->getNotifications() as $notification) {
                $entityManager->remove($notification);
            }
            foreach ($user->getBudgets() as $budget) {
                $entityManager->remove($budget);
            }
            foreach ($user->getRecurringTransactions() as $recurringTransaction) {
                $entityManager->remove($recurringTransaction);
            }

            $entityManager->remove($user);
            $entityManager->flush();
            $this->addFlash('success', 'Compte utilisateur supprime.');
        }

        return $this->redirectToRoute('app_admin_dashboard');
    }

    private function isCurrentUser(User $user): bool
    {
        $currentUser = $this->getUser();

        return $currentUser instanceof User && $currentUser->getId() === $user->getId();
    }
}

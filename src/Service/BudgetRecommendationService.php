<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class BudgetRecommendationService
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(default::OPENAI_API_KEY)%')]
        private readonly ?string $openAiApiKey = null,
    ) {
    }

    /**
     * @param array<int, array{category: string, total: string}> $categoryTotals
     * @return string[]
     */
    public function generate(float $totalIncome, float $totalExpense, array $categoryTotals, array $goals = [], array $budgetHealth = [], string $currency = 'TND'): array
    {
        if ((string) $this->openAiApiKey !== '') {
            $ai = $this->generateWithAi($totalIncome, $totalExpense, $categoryTotals, $goals, $budgetHealth);

            if ($ai !== []) {
                return $ai;
            }
        }

        return $this->generateLocally($totalIncome, $totalExpense, $categoryTotals, $goals, $budgetHealth, $currency);
    }

    /**
     * @param array<int, array{category: string, total: string}> $categoryTotals
     * @param array<int, mixed> $goals
     * @param array<int, mixed> $budgetHealth
     * @return string[]
     */
    private function generateLocally(float $totalIncome, float $totalExpense, array $categoryTotals, array $goals, array $budgetHealth, string $currency): array
    {
        if ($totalIncome <= 0) {
            return ['Ajoutez vos revenus pour obtenir une analyse financiere personnalisee.'];
        }

        $savingRate = ($totalIncome - $totalExpense) / $totalIncome;
        $recommendations = [];

        if ($savingRate >= 0.35) {
            $recommendations[] = sprintf('Vous economisez %.0f%% de vos revenus. Excellent travail.', $savingRate * 100);
        } elseif ($savingRate >= 0.15) {
            $recommendations[] = sprintf('Vous economisez %.0f%%. Essayez de viser 30%% pour renforcer votre marge de securite.', $savingRate * 100);
        } else {
            $recommendations[] = 'Votre epargne est faible. Reduisez les depenses variables pour retrouver plus de marge.';
        }

        foreach ($categoryTotals as $row) {
            $share = ((float) $row['total'] / $totalIncome) * 100;

            if ($share >= 35) {
                $recommendations[] = sprintf('%s represente %.0f%% de vos revenus. Objectif: reduire cette categorie de 15%%.', $row['category'], $share);
                break;
            }
        }

        foreach ($budgetHealth as $budget) {
            if (($budget['ratio'] ?? 0) >= 1) {
                $recommendations[] = sprintf('Votre budget %s est depasse. Gelez les depenses non essentielles de cette categorie jusqu au mois prochain.', $budget['category']);
                break;
            }
        }

        foreach ($goals as $goal) {
            if (method_exists($goal, 'getDeadline') && $goal->getDeadline() && method_exists($goal, 'getTargetAmount')) {
                $remaining = max(0, (float) $goal->getTargetAmount() - (float) $goal->getCurrentAmount());
                $days = max(1, (int) (new \DateTimeImmutable())->diff(\DateTimeImmutable::createFromInterface($goal->getDeadline()))->format('%r%a'));

                if ($remaining > 0 && $days > 0) {
                    $recommendations[] = sprintf('Pour atteindre "%s", mettez de cote environ %.2f %s par jour.', $goal->getName(), $remaining / $days, $currency);
                    break;
                }
            }
        }

        return $recommendations;
    }

    /**
     * @param array<int, array{category: string, total: string}> $categoryTotals
     * @param array<int, mixed> $goals
     * @param array<int, mixed> $budgetHealth
     * @return string[]
     */
    private function generateWithAi(float $totalIncome, float $totalExpense, array $categoryTotals, array $goals, array $budgetHealth): array
    {
        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . (string) $this->openAiApiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => 'gpt-4o-mini',
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Tu es un coach budgetaire tunisien. Reponds uniquement en JSON: {"recommendations":["..."]}. Max 5 recommandations courtes, concretes, non medicales/non legales.',
                        ],
                        [
                            'role' => 'user',
                            'content' => json_encode([
                                'income' => $totalIncome,
                                'expense' => $totalExpense,
                                'categories' => $categoryTotals,
                                'budgets' => $budgetHealth,
                                'goals_count' => count($goals),
                            ], JSON_THROW_ON_ERROR),
                        ],
                    ],
                    'temperature' => 0.35,
                    'response_format' => ['type' => 'json_object'],
                ],
            ]);

            $payload = $response->toArray(false);
            $content = $payload['choices'][0]['message']['content'] ?? '';
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

            if (!isset($decoded['recommendations']) || !is_array($decoded['recommendations'])) {
                return [];
            }

            return array_slice(array_values(array_filter($decoded['recommendations'], 'is_string')), 0, 5);
        } catch (\Throwable) {
            return [];
        }
    }
}

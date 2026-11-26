<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CurrencyConverterService
{
    /** @var array<string, float> */
    private array $fallbackRates = [
        'TND' => 1.0,
        'EUR' => 3.35,
        'USD' => 3.08,
        'GBP' => 3.92,
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(default::EXCHANGE_RATE_API_KEY)%')]
        private readonly ?string $apiKey = null,
    ) {
    }

    public function convert(float $amount, string $from, string $to): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return $amount;
        }

        $rates = $this->rates();

        if (!isset($rates[$from], $rates[$to]) || $rates[$from] <= 0) {
            return $amount;
        }

        return ($amount * $rates[$from]) / $rates[$to];
    }

    /** @return array<string, float> */
    public function rates(): array
    {
        if ((string) $this->apiKey === '') {
            return $this->fallbackRates;
        }

        try {
            $response = $this->httpClient->request('GET', sprintf('https://v6.exchangerate-api.com/v6/%s/latest/TND', (string) $this->apiKey));
            $data = $response->toArray(false);

            if (!isset($data['conversion_rates']) || !is_array($data['conversion_rates'])) {
                return $this->fallbackRates;
            }

            $rates = ['TND' => 1.0];
            foreach (['EUR', 'USD', 'GBP'] as $currency) {
                if (isset($data['conversion_rates'][$currency]) && (float) $data['conversion_rates'][$currency] > 0) {
                    $rates[$currency] = 1 / (float) $data['conversion_rates'][$currency];
                }
            }

            return $rates + $this->fallbackRates;
        } catch (\Throwable) {
            return $this->fallbackRates;
        }
    }
}

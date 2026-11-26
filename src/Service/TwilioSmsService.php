<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class TwilioSmsService
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(default::TWILIO_ACCOUNT_SID)%')]
        private readonly ?string $accountSid = null,
        #[Autowire('%env(default::TWILIO_AUTH_TOKEN)%')]
        private readonly ?string $authToken = null,
        #[Autowire('%env(default::TWILIO_FROM)%')]
        private readonly ?string $from = null,
    ) {
    }

    public function isConfigured(): bool
    {
        return (string) $this->accountSid !== '' && (string) $this->authToken !== '' && (string) $this->from !== '';
    }

    public function send(?string $to, string $message): bool
    {
        if (!$this->isConfigured() || !$to) {
            return false;
        }

        try {
            $this->httpClient->request('POST', sprintf('https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json', (string) $this->accountSid), [
                'auth_basic' => [(string) $this->accountSid, (string) $this->authToken],
                'body' => [
                    'From' => (string) $this->from,
                    'To' => $to,
                    'Body' => $message,
                ],
            ]);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}

<?php

namespace App\Service;

use App\Entity\Goal;

class GoogleCalendarService
{
    public function goalReminderUrl(Goal $goal): ?string
    {
        if (!$goal->getDeadline()) {
            return null;
        }

        $deadline = \DateTimeImmutable::createFromInterface($goal->getDeadline());
        $date = $deadline->format('Ymd');
        $title = 'SmartFinance - Objectif: ' . $goal->getName();
        $details = sprintf(
            'Objectif d epargne: %s / %s TND',
            $goal->getCurrentAmount(),
            $goal->getTargetAmount()
        );

        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE',
            'text' => $title,
            'dates' => $date . '/' . $deadline->modify('+1 day')->format('Ymd'),
            'details' => $details,
        ]);
    }
}

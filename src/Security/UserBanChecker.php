<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class UserBanChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User || !$user->isBanned()) {
            return;
        }

        throw new CustomUserMessageAccountStatusException(sprintf(
            'Votre compte est bloque jusqu au %s.',
            $user->getBannedUntil()?->format('d/m/Y H:i')
        ));
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}

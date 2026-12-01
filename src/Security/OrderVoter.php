<?php

namespace App\Security;

use App\Entity\Order;
use App\Entity\User;
use App\Service\TariffPolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** Une commande est visible par son client et par le personnel, pas par un autre client. */
final class OrderVoter extends Voter
{
    public const VIEW = 'ORDER_VIEW';

    public function __construct(private readonly TariffPolicy $policy)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$subject instanceof Order) {
            return false;
        }

        return $this->policy->isStaff($user) || $subject->getCustomer()?->getId() === $user->getId();
    }
}

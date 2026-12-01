<?php

namespace App\Tests\Service;

use App\Entity\Tariff;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Service\TariffPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

/** R9 : qui peut vendre quel tarif. Test unitaire, sans base de données. */
final class TariffPolicyTest extends TestCase
{
    private TariffPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new TariffPolicy(new RoleHierarchy([
            'ROLE_BOX_OFFICE' => ['ROLE_CLIENT'],
            'ROLE_ADMIN' => ['ROLE_BOX_OFFICE'],
        ]));
    }

    private function user(string ...$roles): User
    {
        return (new User())->setEmail('x@test.local')->setRoles($roles);
    }

    private function invitation(): Tariff
    {
        return (new Tariff())->setCode(Tariff::INVITATION)->setLabel('Invitation')->setStaffOnly(true);
    }

    public function testFullTariffIsOpenToEveryone(): void
    {
        $full = (new Tariff())->setCode(Tariff::FULL)->setLabel('Plein tarif');

        $this->policy->assertCanSell($full, null, 1);
        $this->policy->assertCanSell($full, $this->user('ROLE_CLIENT'), 1);

        $this->addToAssertionCount(1);
    }

    public function testInvitationIsRefusedWithoutSeller(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->policy->assertCanSell($this->invitation(), null, 1, 'Presse');
    }

    public function testInvitationIsRefusedToAClient(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->policy->assertCanSell($this->invitation(), $this->user('ROLE_CLIENT'), 1, 'Presse');
    }

    public function testInvitationIsAllowedToBoxOfficeAndAdmin(): void
    {
        $this->policy->assertCanSell($this->invitation(), $this->user('ROLE_BOX_OFFICE'), 1, 'Presse');
        // L'administrateur n'a que ROLE_ADMIN : il hérite du guichet par la hiérarchie.
        $this->policy->assertCanSell($this->invitation(), $this->user('ROLE_ADMIN'), 1, 'Presse');

        $this->addToAssertionCount(1);
    }

    public function testInvitationNeedsAMotive(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->policy->assertCanSell($this->invitation(), $this->user('ROLE_BOX_OFFICE'), 1, '   ');
    }

    public function testGroupTariffNeedsTheMinimumQuantity(): void
    {
        $group = (new Tariff())->setCode(Tariff::GROUP)->setLabel('Groupe')->setGroupThreshold(10);

        $this->policy->assertCanSell($group, null, 10);

        $this->expectException(BusinessRuleException::class);
        $this->policy->assertCanSell($group, null, 9);
    }
}

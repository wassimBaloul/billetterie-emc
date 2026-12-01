<?php

namespace App\Tests\Support;

use App\Dto\CartLine;
use App\Entity\Event;
use App\Entity\Order;
use App\Entity\Performance;
use App\Entity\PriceRule;
use App\Entity\Seat;
use App\Entity\SeatingPlan;
use App\Entity\Tariff;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use App\Enum\EventType;
use App\Enum\OrderChannel;
use App\Enum\PerformanceStatus;
use App\Service\CheckoutService;
use App\Service\PerformanceSeatGenerator;
use App\Service\RefundService;
use App\Service\SeatHoldService;
use App\Service\SimulatedPaymentGateway;
use App\Service\TariffPolicy;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

/**
 * Base des tests qui touchent la base MySQL de test. Chaque test repart d'une base vide :
 * les tests de concurrence ont besoin de vraies transactions validées, on ne peut donc pas
 * se contenter d'annuler une transaction globale à la fin de chaque test.
 */
abstract class DatabaseTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;
    protected Connection $db;
    protected SimulatedPaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine')->getManager();
        $this->db = $this->em->getConnection();
        $this->gateway = new SimulatedPaymentGateway();
        $this->truncateAll();
    }

    private function truncateAll(): void
    {
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->db->createSchemaManager()->listTableNames() as $table) {
            if ('doctrine_migration_versions' !== $table) {
                $this->db->executeStatement(sprintf('TRUNCATE TABLE `%s`', $table));
            }
        }
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        $this->em->clear();
    }

    // ---- Services construits à la main (même câblage que le conteneur) ----

    protected function holds(): SeatHoldService
    {
        return new SeatHoldService($this->db, new NativeClock(), 10);
    }

    protected function policy(): TariffPolicy
    {
        return new TariffPolicy(new RoleHierarchy([
            'ROLE_BOX_OFFICE' => ['ROLE_CLIENT'],
            'ROLE_ADMIN' => ['ROLE_BOX_OFFICE'],
        ]));
    }

    protected function checkoutService(): CheckoutService
    {
        return new CheckoutService($this->em, new NativeClock(), $this->holds(), $this->policy(), $this->gateway);
    }

    protected function refundService(): RefundService
    {
        return new RefundService($this->em, new NativeClock(), $this->policy(), 48);
    }

    // ---- Données de test ----

    /** @param string $startsIn délai avant la représentation, au format de DateTimeImmutable ('+7 days') */
    protected function createScenario(string $startsIn = '+7 days', int $seatCount = 6): Scenario
    {
        $s = new Scenario();

        $venue = (new Venue())->setName('Salle de test');
        $plan = (new SeatingPlan())->setVenue($venue)->setName('Plan de test');
        $s->zone = (new Zone())->setSeatingPlan($plan)->setName('Orchestre')->setPosition(1);
        $this->em->persist($venue);
        $this->em->persist($plan);
        $this->em->persist($s->zone);
        for ($n = 1; $n <= $seatCount; ++$n) {
            $seat = (new Seat())->setZone($s->zone)->setRowLabel('A')->setNumber($n);
            $this->em->persist($seat);
            $s->seats[] = $seat;
        }

        $event = (new Event())->setTitle('Spectacle de test')->setType(EventType::Theatre);
        $this->em->persist($event);
        $s->performance = (new Performance())
            ->setEvent($event)
            ->setSeatingPlan($plan)
            ->setStartsAt(new \DateTimeImmutable($startsIn))
            ->setStatus(PerformanceStatus::OnSale);
        $this->em->persist($s->performance);

        // code => [libellé, seuil de groupe, justificatif, réservé au personnel, prix en centimes]
        $definitions = [
            Tariff::FULL => ['Plein tarif', null, false, false, 10000],
            Tariff::REDUCED => ['Tarif réduit', null, true, false, 6000],
            Tariff::GROUP => ['Tarif groupe', 3, false, false, 8000],
            Tariff::INVITATION => ['Invitation', null, false, true, 0],
        ];
        foreach ($definitions as $code => [$label, $threshold, $proof, $staff, $price]) {
            $tariff = (new Tariff())->setCode($code)->setLabel($label)->setGroupThreshold($threshold)
                ->setRequiresProof($proof)->setStaffOnly($staff);
            $this->em->persist($tariff);
            $s->tariffs[$code] = $tariff;
            $this->em->persist(
                (new PriceRule())->setPerformance($s->performance)->setZone($s->zone)->setTariff($tariff)->setAmountCents($price)
            );
        }

        $s->client = $this->createUser('client@test.local', []);
        $s->otherClient = $this->createUser('autre@test.local', []);
        $s->boxOffice = $this->createUser('guichet@test.local', ['ROLE_BOX_OFFICE']);
        $s->admin = $this->createUser('admin@test.local', ['ROLE_ADMIN']);

        $this->em->flush();
        (new PerformanceSeatGenerator($this->db))->generate($s->performance);

        return $s;
    }

    /** @param list<string> $roles */
    private function createUser(string $email, array $roles): User
    {
        $user = (new User())->setEmail($email)->setFullName($email)->setRoles($roles)->setPassword('non-utilise');
        $this->em->persist($user);

        return $user;
    }

    // ---- Raccourcis ----

    /** Ligne performance_seat de la place à la position $index. */
    protected function seatRow(Scenario $s, int $index): array
    {
        return $this->db->fetchAssociative(
            'SELECT * FROM performance_seat WHERE performance_id = ? AND seat_id = ?',
            [$s->performance->getId(), $s->seatId($index)],
        );
    }

    protected function countRows(string $table): int
    {
        return (int) $this->db->fetchOne(sprintf('SELECT COUNT(*) FROM `%s`', $table));
    }

    /**
     * Fait expirer la retenue d'une place (sans attendre dix minutes).
     */
    protected function expireHold(Scenario $s, int $index): void
    {
        $this->db->executeStatement(
            'UPDATE performance_seat SET hold_expires_at = ? WHERE performance_id = ? AND seat_id = ?',
            ['2000-01-01 00:00:00', $s->performance->getId(), $s->seatId($index)],
        );
    }

    /**
     * @param array<int, string> $plan position de la place => code du tarif
     *
     * @return list<CartLine>
     */
    protected function lines(Scenario $s, array $plan): array
    {
        $lines = [];
        foreach ($plan as $index => $tariffCode) {
            $lines[] = new CartLine($s->seatId($index), $s->tariffs[$tariffCode]);
        }

        return $lines;
    }

    /**
     * Retient puis paie des places en ligne pour un client.
     *
     * @param array<int, string> $plan position de la place => code du tarif
     */
    protected function payOrder(Scenario $s, array $plan, User $customer, string $token = 'jeton-test'): Order
    {
        $this->holds()->hold($s->performance, array_map(fn (int $i): int => $s->seatId($i), array_keys($plan)), $token);

        return $this->checkoutService()->checkout(
            $s->performance,
            $this->lines($s, $plan),
            $token,
            OrderChannel::Online,
            $customer,
        );
    }
}

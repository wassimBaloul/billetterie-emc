<?php

namespace App\DataFixtures;

use App\Entity\Event;
use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\Performance;
use App\Entity\PerformanceSeat;
use App\Entity\PriceRule;
use App\Entity\Refund;
use App\Entity\Seat;
use App\Entity\SeatingPlan;
use App\Entity\Tariff;
use App\Entity\Ticket;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use App\Enum\EventType;
use App\Enum\OrderChannel;
use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use App\Enum\PerformanceStatus;
use App\Enum\SeatStatus;
use App\Enum\TicketStatus;
use App\Service\PerformanceSeatGenerator;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Données de démonstration : une salle de 400 places, deux configurations,
 * quatre événements, des ventes en ligne et au guichet, une commande remboursée.
 */
class AppFixtures extends Fixture
{
    /** @var array<string, Tariff> */
    private array $tariffs = [];
    /** @var array<int, array<string, array<string, int>>> prix[perfId][zone][tarif] en centimes */
    private array $prices = [];
    /** @var array<string, User> */
    private array $users = [];

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        private readonly PerformanceSeatGenerator $generator,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->createUsers($manager);
        $this->createTariffs($manager);

        $venue = (new Venue())->setName('Théâtre Al Massira')->setAddress('Avenue Hassan II, Agadir');
        $manager->persist($venue);

        // Plan 1 : assis (240 + 160 = 400)
        $seated = (new SeatingPlan())->setVenue($venue)->setName('Configuration assise');
        $manager->persist($seated);
        $orchestre = $this->createZone($manager, $seated, 'Orchestre', 1, false);
        $balcon = $this->createZone($manager, $seated, 'Balcon', 2, false);
        $this->createSeats($manager, $orchestre, 12, 20, 0);
        $this->createSeats($manager, $balcon, 8, 20, 12 * 30 + 40);

        // Plan 2 : concert avec fosse debout (300 + 100 = 400)
        $standing = (new SeatingPlan())->setVenue($venue)->setName('Concert fosse debout');
        $manager->persist($standing);
        $fosse = $this->createZone($manager, $standing, 'Fosse', 1, true);
        $balconConcert = $this->createZone($manager, $standing, 'Balcon', 2, false);
        for ($n = 1; $n <= 300; ++$n) {
            $manager->persist((new Seat())->setZone($fosse)->setRowLabel('F')->setNumber($n));
        }
        $this->createSeats($manager, $balconConcert, 5, 20, 12 * 30 + 40);
        $manager->flush();

        $today = new \DateTimeImmutable('today');
        $malade = $this->createEvent($manager, 'Le Malade imaginaire', EventType::Theatre, 'Comédie-ballet de Molière, mise en scène de la troupe Atlas.');
        $nuits = $this->createEvent($manager, 'Les Nuits d\'Agadir', EventType::Concert, 'Soirée musique du monde avec trois groupes régionaux.');
        $conf = $this->createEvent($manager, 'L\'IA et l\'éducation', EventType::Conference, 'Conférence-débat avec des enseignants-chercheurs.');
        $recital = $this->createEvent($manager, 'Récital de piano', EventType::Concert, 'Œuvres de Chopin et Ravel.');

        $perfs = [
            'malade_past' => $this->createPerformance($manager, $malade, $seated, $today->modify('-5 days 20:30'), PerformanceStatus::Done, 1.0),
            'malade_1' => $this->createPerformance($manager, $malade, $seated, $today->modify('+6 days 20:30'), PerformanceStatus::OnSale, 1.0),
            'malade_2' => $this->createPerformance($manager, $malade, $seated, $today->modify('+7 days 20:30'), PerformanceStatus::OnSale, 1.0),
            'nuits_1' => $this->createPerformance($manager, $nuits, $standing, $today->modify('+12 days 21:00'), PerformanceStatus::OnSale, 1.0),
            'nuits_2' => $this->createPerformance($manager, $nuits, $standing, $today->modify('+13 days 21:00'), PerformanceStatus::OnSale, 1.0),
            'conf' => $this->createPerformance($manager, $conf, $seated, $today->modify('+9 days 18:00'), PerformanceStatus::OnSale, 0.4),
            'recital' => $this->createPerformance($manager, $recital, $seated, $today->modify('+20 days 19:30'), PerformanceStatus::OnSale, 1.2),
        ];
        $manager->flush();

        foreach ($perfs as $perf) {
            $this->generator->generate($perf);
        }

        // [représentation, zone, tarif, quantité, canal, client]
        $sales = [
            ['malade_past', 'Orchestre', 'full', 4, 'online', 'client1'],
            ['malade_past', 'Orchestre', 'reduced', 2, 'online', 'client2'],
            ['malade_past', 'Orchestre', 'group', 10, 'online', 'client3'],
            ['malade_past', 'Orchestre', 'full', 6, 'box_office', null],
            ['malade_past', 'Balcon', 'full', 3, 'box_office', null],
            ['malade_past', 'Balcon', 'reduced', 5, 'online', 'client1'],
            ['malade_1', 'Orchestre', 'full', 2, 'online', 'client2'],
            ['malade_1', 'Orchestre', 'reduced', 2, 'box_office', null],
            ['malade_1', 'Balcon', 'full', 4, 'online', 'client3'],
            ['malade_2', 'Orchestre', 'full', 3, 'online', 'client1'],
            ['nuits_1', 'Fosse', 'full', 6, 'online', 'client1'],
            ['nuits_1', 'Fosse', 'reduced', 4, 'online', 'client2'],
            ['nuits_1', 'Fosse', 'group', 12, 'online', 'client3'],
            ['nuits_1', 'Balcon', 'full', 2, 'box_office', null],
            ['conf', 'Orchestre', 'full', 5, 'online', 'client2'],
            ['conf', 'Orchestre', 'invitation', 3, 'box_office', null],
            ['recital', 'Orchestre', 'full', 2, 'online', 'client3'],
        ];
        foreach ($sales as [$key, $zoneName, $tariffCode, $qty, $channel, $client]) {
            $this->sell($manager, $perfs[$key], $zoneName, $tariffCode, $qty, OrderChannel::from($channel), $client ? $this->users[$client] : null);
        }

        // Une commande payée puis remboursée (places libérées, billets annulés)
        $refunded = $this->sell($manager, $perfs['malade_1'], 'Balcon', 'full', 2, OrderChannel::Online, $this->users['client1']);
        $this->refund($manager, $refunded, 'Annulation demandée par le client');

        $manager->flush();
    }

    private function createUsers(ObjectManager $manager): void
    {
        $defs = [
            'admin' => ['admin@billetterie.local', 'Administrateur', ['ROLE_ADMIN'], 'admin123'],
            'guichet' => ['guichet@billetterie.local', 'Guichetier Salma', ['ROLE_BOX_OFFICE'], 'guichet123'],
            'client1' => ['client1@billetterie.local', 'Youssef Amrani', ['ROLE_CLIENT'], 'client123'],
            'client2' => ['client2@billetterie.local', 'Khadija Benali', ['ROLE_CLIENT'], 'client123'],
            'client3' => ['client3@billetterie.local', 'Omar Idrissi', ['ROLE_CLIENT'], 'client123'],
        ];
        foreach ($defs as $key => [$email, $name, $roles, $plain]) {
            $user = (new User())->setEmail($email)->setFullName($name)->setRoles($roles);
            $user->setPassword($this->hasher->hashPassword($user, $plain));
            $manager->persist($user);
            $this->users[$key] = $user;
        }
    }

    private function createTariffs(ObjectManager $manager): void
    {
        $defs = [
            Tariff::FULL => ['Plein tarif', null, false, false],
            Tariff::REDUCED => ['Tarif réduit (étudiant, senior)', null, true, false],
            Tariff::GROUP => ['Tarif groupe', 10, false, false],
            Tariff::INVITATION => ['Invitation', null, false, true],
        ];
        foreach ($defs as $code => [$label, $threshold, $proof, $staff]) {
            $tariff = (new Tariff())->setCode($code)->setLabel($label)->setGroupThreshold($threshold)
                ->setRequiresProof($proof)->setStaffOnly($staff);
            $manager->persist($tariff);
            $this->tariffs[$code] = $tariff;
        }
    }

    private function createZone(ObjectManager $manager, SeatingPlan $plan, string $name, int $position, bool $standing): Zone
    {
        $zone = (new Zone())->setSeatingPlan($plan)->setName($name)->setPosition($position)->setStanding($standing);
        $plan->getZones()->add($zone); // côté inverse, utilisé pour créer les prix
        $manager->persist($zone);

        return $zone;
    }

    private function createSeats(ObjectManager $manager, Zone $zone, int $rows, int $perRow, int $yOffset): void
    {
        for ($r = 0; $r < $rows; ++$r) {
            for ($n = 1; $n <= $perRow; ++$n) {
                $manager->persist(
                    (new Seat())->setZone($zone)->setRowLabel(chr(ord('A') + $r))->setNumber($n)
                        ->setX($n * 30)->setY($yOffset + $r * 30)
                );
            }
        }
    }

    private function createEvent(ObjectManager $manager, string $title, EventType $type, string $description): Event
    {
        $event = (new Event())->setTitle($title)->setType($type)->setDescription($description);
        $manager->persist($event);

        return $event;
    }

    private function createPerformance(
        ObjectManager $manager,
        Event $event,
        SeatingPlan $plan,
        \DateTimeImmutable $startsAt,
        PerformanceStatus $status,
        float $factor,
    ): Performance {
        $performance = (new Performance())->setEvent($event)->setSeatingPlan($plan)->setStartsAt($startsAt)->setStatus($status);
        $manager->persist($performance);
        $manager->flush(); // l'identifiant est nécessaire pour les prix et les places

        // Prix en MAD par zone et tarif, ajustés par le facteur de l'événement.
        $base = [
            'Orchestre' => ['full' => 250, 'reduced' => 150, 'group' => 200, 'invitation' => 0],
            'Balcon' => ['full' => 180, 'reduced' => 110, 'group' => 150, 'invitation' => 0],
            'Fosse' => ['full' => 200, 'reduced' => 120, 'group' => 160, 'invitation' => 0],
        ];
        foreach ($plan->getZones() as $zone) {
            foreach ($base[$zone->getName()] as $code => $mad) {
                $cents = (int) round($mad * $factor) * 100;
                $manager->persist(
                    (new PriceRule())->setPerformance($performance)->setZone($zone)
                        ->setTariff($this->tariffs[$code])->setAmountCents($cents)
                );
                $this->prices[$performance->getId()][$zone->getName()][$code] = $cents;
            }
        }

        return $performance;
    }

    private function sell(
        ObjectManager $manager,
        Performance $performance,
        string $zoneName,
        string $tariffCode,
        int $quantity,
        OrderChannel $channel,
        ?User $customer,
    ): Order {
        $seats = $manager->createQuery(
            'SELECT ps FROM App\Entity\PerformanceSeat ps
             JOIN ps.seat s JOIN s.zone z
             WHERE ps.performance = :p AND z.name = :zone AND ps.status = :status
             ORDER BY s.id'
        )
            ->setParameter('p', $performance)
            ->setParameter('zone', $zoneName)
            ->setParameter('status', SeatStatus::Free->value)
            ->setMaxResults($quantity)
            ->getResult();

        if (count($seats) < $quantity) {
            throw new \RuntimeException('Pas assez de places libres pour les données de démonstration.');
        }

        $unit = $this->prices[$performance->getId()][$zoneName][$tariffCode];
        $paidAt = $performance->getStartsAt()->modify('-' . random_int(2, 14) . ' days');

        $order = (new Order())->setChannel($channel)->setStatus(OrderStatus::Paid)
            ->setCustomer($customer)->setCreatedAt($paidAt)->setPaidAt($paidAt)
            ->setTotalCents($unit * $quantity);
        if (OrderChannel::BoxOffice === $channel) {
            $order->setSoldBy($this->users['guichet']);
            if (Tariff::INVITATION === $tariffCode) {
                $order->setNote('Invitation : partenaires de la conférence');
            }
        }
        $manager->persist($order);

        foreach ($seats as $ps) {
            /** @var PerformanceSeat $ps */
            $ps->setStatus(SeatStatus::Sold)->setOrder($order);
            $ticket = (new Ticket())->setOrder($order)->setPerformanceSeat($ps)
                ->setTariff($this->tariffs[$tariffCode])->setPriceCents($unit);
            $order->getTickets()->add($ticket);
            $manager->persist($ticket);
        }

        $payment = (new Payment())->setOrder($order)->setAmountCents($order->getTotalCents())
            ->setStatus(PaymentStatus::Succeeded);
        $order->getPayments()->add($payment);
        $manager->persist($payment);
        $manager->flush();

        return $order;
    }

    private function refund(ObjectManager $manager, Order $order, string $reason): void
    {
        $order->setStatus(OrderStatus::Refunded)->setCancelledAt(new \DateTimeImmutable());
        foreach ($order->getTickets() as $ticket) {
            $ticket->setStatus(TicketStatus::Cancelled);
            $ps = $ticket->getPerformanceSeat();
            $ps->setStatus(SeatStatus::Free)->setOrder(null);
        }
        foreach ($order->getPayments() as $payment) {
            $payment->setStatus(PaymentStatus::Refunded);
            $refund = (new Refund())->setPayment($payment)->setAmountCents($payment->getAmountCents())
                ->setReason($reason)->setIdempotencyKey('refund-order-' . $order->getId());
            $payment->getRefunds()->add($refund);
            $manager->persist($refund);
        }
        $manager->flush();
    }
}

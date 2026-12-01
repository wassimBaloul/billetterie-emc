<?php

namespace App\Tests\Service;

use App\Exception\SeatUnavailableException;
use App\Service\SeatHoldService;
use App\Tests\Support\DatabaseTestCase;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Symfony\Component\Clock\NativeClock;

/**
 * R1 sous concurrence, avec deux vraies connexions MySQL dans le même test.
 *
 * Un test avec deux processus en parallèle serait instable. Ici l'ordre est contrôlé : le client A
 * retient une place dans une transaction qu'il n'a pas encore validée, pendant que le client B,
 * sur sa propre connexion, essaie la même place.
 */
final class SeatHoldConcurrencyTest extends DatabaseTestCase
{
    public function testSecondConnectionIsBlockedThenLosesTheSeat(): void
    {
        $s = $this->createScenario();

        // Connexion indépendante pour le client B, avec une attente de verrou courte (1 s).
        $connectionB = DriverManager::getConnection($this->db->getParams());
        $connectionB->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
        $holdsB = new SeatHoldService($connectionB, new NativeClock(), 10);

        // Client A : retient la place dans une transaction ouverte (verrou tenu, rien de validé).
        $this->db->beginTransaction();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');

        // Client B : tant que A n'a pas validé, MySQL le fait attendre sur la même ligne.
        try {
            $holdsB->hold($s->performance, [$s->seatId(0)], 'client-B');
            self::fail('B ne devrait pas pouvoir toucher la place pendant que A détient le verrou.');
        } catch (LockWaitTimeoutException) {
            // attendu : B est sérialisé derrière A
        }

        $this->db->commit();

        // A a validé : B voit maintenant la place retenue par A et perd.
        try {
            $holdsB->hold($s->performance, [$s->seatId(0)], 'client-B');
            self::fail('B ne devrait pas obtenir une place déjà retenue par A.');
        } catch (SeatUnavailableException) {
            // attendu
        }

        $row = $this->seatRow($s, 0);
        self::assertSame('held', $row['status']);
        self::assertSame('client-A', $row['hold_token']);
    }
}

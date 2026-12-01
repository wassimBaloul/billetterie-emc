<?php

namespace App\Service;

use App\Entity\Performance;
use App\Enum\PerformanceStatus;
use App\Exception\BusinessRuleException;
use App\Exception\SeatUnavailableException;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Retenue temporaire des places (règles R1 et R2).
 *
 * La règle « une place ne se vend qu'une fois » est appliquée par la base de données :
 * la retenue est un UPDATE conditionnel sur performance_seat. MySQL verrouille les lignes
 * touchées, donc deux clients qui visent la même place sont sérialisés et le second voit
 * la place déjà retenue. Le service compare ensuite le nombre de lignes modifiées au nombre
 * de places demandées : si une seule manque, tout est annulé (tout ou rien).
 */
final class SeatHoldService
{
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
        #[Autowire('%app.hold_duration_minutes%')]
        private readonly int $holdMinutes,
    ) {
    }

    /**
     * Retient des places pour un client identifié par son jeton (par exemple l'identifiant de session).
     * Un client peut renouveler sa propre retenue.
     *
     * @param list<int> $seatIds identifiants des Seat (pas des PerformanceSeat)
     *
     * @return \DateTimeImmutable date d'expiration de la retenue
     *
     * @throws BusinessRuleException    ventes fermées, aucune place, jeton vide
     * @throws SeatUnavailableException au moins une place n'est pas libre
     */
    public function hold(Performance $performance, array $seatIds, string $holdToken): \DateTimeImmutable
    {
        $seatIds = array_values(array_unique(array_map('intval', $seatIds)));
        if ([] === $seatIds) {
            throw new BusinessRuleException('Aucune place sélectionnée.');
        }
        if ('' === $holdToken) {
            throw new BusinessRuleException('Le jeton de retenue est obligatoire.');
        }

        $this->assertOnSale($performance);

        $now = $this->clock->now();
        $expires = $now->modify(sprintf('+%d minutes', $this->holdMinutes));

        $this->connection->beginTransaction();
        try {
            $this->connection->executeStatement(
                'UPDATE performance_seat
                 SET status = :held_new, hold_token = :token_new, hold_expires_at = :expires
                 WHERE performance_id = :performance
                   AND seat_id IN (:seats)
                   AND (status = :free
                        OR (status = :held_old AND (hold_expires_at < :now OR hold_token = :token_old)))',
                [
                    'held_new' => 'held',
                    'token_new' => $holdToken,
                    'expires' => $expires->format(self::DATE_FORMAT),
                    'performance' => $performance->getId(),
                    'seats' => $seatIds,
                    'free' => 'free',
                    'held_old' => 'held',
                    'now' => $now->format(self::DATE_FORMAT),
                    'token_old' => $holdToken,
                ],
                ['seats' => ArrayParameterType::INTEGER],
            );

            // MySQL renvoie le nombre de lignes *modifiées*, pas *trouvées* : renouveler sa propre
            // retenue dans la même seconde ne change rien et renverrait 0. On vérifie donc l'état
            // final : toutes les places demandées doivent appartenir à ce jeton. Les verrous posés
            // par l'UPDATE sont encore tenus (transaction ouverte), personne ne peut s'intercaler.
            $owned = (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM performance_seat
                 WHERE performance_id = :performance
                   AND seat_id IN (:seats)
                   AND status = :held
                   AND hold_token = :token
                   AND hold_expires_at = :expires',
                [
                    'performance' => $performance->getId(),
                    'seats' => $seatIds,
                    'held' => 'held',
                    'token' => $holdToken,
                    'expires' => $expires->format(self::DATE_FORMAT),
                ],
                ['seats' => ArrayParameterType::INTEGER],
            );

            if ($owned !== \count($seatIds)) {
                throw new SeatUnavailableException(
                    'Une ou plusieurs places ne sont plus disponibles. Veuillez refaire votre choix.'
                );
            }

            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }

        return $expires;
    }

    /** Libère toutes les places retenues avec ce jeton (le client abandonne ou change de choix). */
    public function release(string $holdToken): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE performance_seat
             SET status = :free, hold_token = NULL, hold_expires_at = NULL
             WHERE status = :held AND hold_token = :token',
            ['free' => 'free', 'held' => 'held', 'token' => $holdToken],
        );
    }

    /** Libère les retenues expirées. Appelée par la commande planifiée app:holds:release-expired. */
    public function releaseExpired(): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE performance_seat
             SET status = :free, hold_token = NULL, hold_expires_at = NULL
             WHERE status = :held AND hold_expires_at < :now',
            [
                'free' => 'free',
                'held' => 'held',
                'now' => $this->clock->now()->format(self::DATE_FORMAT),
            ],
        );
    }

    /** @throws BusinessRuleException si la représentation n'est pas en vente ou a déjà commencé */
    public function assertOnSale(Performance $performance): void
    {
        if (PerformanceStatus::OnSale !== $performance->getStatus()) {
            throw new BusinessRuleException('Les ventes sont fermées pour cette représentation.');
        }
        if ($performance->getStartsAt() <= $this->clock->now()) {
            throw new BusinessRuleException('Cette représentation a déjà commencé.');
        }
    }
}

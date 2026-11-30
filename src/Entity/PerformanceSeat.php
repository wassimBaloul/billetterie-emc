<?php

namespace App\Entity;

use App\Enum\SeatStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * État d'une place pour une représentation. C'est cette ligne qui passe de
 * libre à retenue puis vendue, par un UPDATE conditionnel atomique.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_performance_seat', columns: ['performance_id', 'seat_id'])]
#[ORM\Index(name: 'idx_ps_status', columns: ['performance_id', 'status'])]
#[ORM\Index(name: 'idx_ps_hold', columns: ['status', 'hold_expires_at'])]
class PerformanceSeat
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Performance $performance = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Seat $seat = null;

    #[ORM\Column(enumType: SeatStatus::class, length: 10)]
    private SeatStatus $status = SeatStatus::Free;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $holdExpiresAt = null;

    /** Identifiant de la session de réservation qui détient la retenue. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $holdToken = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Order $order = null;

    public function getId(): ?int { return $this->id; }
    public function getPerformance(): ?Performance { return $this->performance; }
    public function setPerformance(?Performance $p): static { $this->performance = $p; return $this; }
    public function getSeat(): ?Seat { return $this->seat; }
    public function setSeat(?Seat $seat): static { $this->seat = $seat; return $this; }
    public function getStatus(): SeatStatus { return $this->status; }
    public function setStatus(SeatStatus $status): static { $this->status = $status; return $this; }
    public function getHoldExpiresAt(): ?\DateTimeImmutable { return $this->holdExpiresAt; }
    public function setHoldExpiresAt(?\DateTimeImmutable $d): static { $this->holdExpiresAt = $d; return $this; }
    public function getHoldToken(): ?string { return $this->holdToken; }
    public function setHoldToken(?string $t): static { $this->holdToken = $t; return $this; }
    public function getOrder(): ?Order { return $this->order; }
    public function setOrder(?Order $order): static { $this->order = $order; return $this; }
}

<?php

namespace App\Entity;

use App\Enum\RefundStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_refund_idem', columns: ['idempotency_key'])]
class Refund
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'refunds')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Payment $payment = null;

    #[ORM\Column]
    private int $amountCents = 0;

    #[ORM\Column(enumType: RefundStatus::class, length: 20)]
    private RefundStatus $status = RefundStatus::Done;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $reason = null;

    /** Rejouer le même remboursement ne crée pas de doublon (contrainte unique). */
    #[ORM\Column(length: 64)]
    private string $idempotencyKey = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getPayment(): ?Payment { return $this->payment; }
    public function setPayment(?Payment $payment): static { $this->payment = $payment; return $this; }
    public function getAmountCents(): int { return $this->amountCents; }
    public function setAmountCents(int $a): static { $this->amountCents = $a; return $this; }
    public function getStatus(): RefundStatus { return $this->status; }
    public function setStatus(RefundStatus $status): static { $this->status = $status; return $this; }
    public function getReason(): ?string { return $this->reason; }
    public function setReason(?string $reason): static { $this->reason = $reason; return $this; }
    public function getIdempotencyKey(): string { return $this->idempotencyKey; }
    public function setIdempotencyKey(string $k): static { $this->idempotencyKey = $k; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}

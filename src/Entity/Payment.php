<?php

namespace App\Entity;

use App\Enum\PaymentStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_payment_idem', columns: ['idempotency_key'])]
class Payment
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'payments')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Order $order = null;

    #[ORM\Column]
    private int $amountCents = 0;

    #[ORM\Column(enumType: PaymentStatus::class, length: 20)]
    private PaymentStatus $status = PaymentStatus::Pending;

    #[ORM\Column(length: 64)]
    private string $idempotencyKey = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Refund> */
    #[ORM\OneToMany(targetEntity: Refund::class, mappedBy: 'payment', cascade: ['persist'])]
    private Collection $refunds;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->idempotencyKey = bin2hex(random_bytes(16));
        $this->refunds = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getOrder(): ?Order { return $this->order; }
    public function setOrder(?Order $order): static { $this->order = $order; return $this; }
    public function getAmountCents(): int { return $this->amountCents; }
    public function setAmountCents(int $a): static { $this->amountCents = $a; return $this; }
    public function getStatus(): PaymentStatus { return $this->status; }
    public function setStatus(PaymentStatus $status): static { $this->status = $status; return $this; }
    public function getIdempotencyKey(): string { return $this->idempotencyKey; }
    public function setIdempotencyKey(string $k): static { $this->idempotencyKey = $k; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    /** @return Collection<int, Refund> */
    public function getRefunds(): Collection { return $this->refunds; }
}

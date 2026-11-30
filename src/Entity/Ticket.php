<?php

namespace App\Entity;

use App\Enum\TicketStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_ticket_qr', columns: ['qr_token'])]
class Ticket
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'tickets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Order $order = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?PerformanceSeat $performanceSeat = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Tariff $tariff = null;

    /** Prix figé à la vente : une modification ultérieure du tarif ne l'affecte pas. */
    #[ORM\Column]
    private int $priceCents = 0;

    #[ORM\Column(length: 64)]
    private string $qrToken = '';

    #[ORM\Column(enumType: TicketStatus::class, length: 20)]
    private TicketStatus $status = TicketStatus::Valid;

    public function __construct()
    {
        $this->qrToken = bin2hex(random_bytes(24));
    }

    public function getId(): ?int { return $this->id; }
    public function getOrder(): ?Order { return $this->order; }
    public function setOrder(?Order $order): static { $this->order = $order; return $this; }
    public function getPerformanceSeat(): ?PerformanceSeat { return $this->performanceSeat; }
    public function setPerformanceSeat(?PerformanceSeat $ps): static { $this->performanceSeat = $ps; return $this; }
    public function getTariff(): ?Tariff { return $this->tariff; }
    public function setTariff(?Tariff $tariff): static { $this->tariff = $tariff; return $this; }
    public function getPriceCents(): int { return $this->priceCents; }
    public function setPriceCents(int $priceCents): static { $this->priceCents = $priceCents; return $this; }
    public function getQrToken(): string { return $this->qrToken; }
    public function getStatus(): TicketStatus { return $this->status; }
    public function setStatus(TicketStatus $status): static { $this->status = $status; return $this; }
    public function __toString(): string { return 'Billet #' . $this->id; }
}

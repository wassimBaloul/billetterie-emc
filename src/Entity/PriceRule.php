<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Prix d'un tarif pour une zone d'une représentation (en centimes). */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_price_rule', columns: ['performance_id', 'zone_id', 'tariff_id'])]
class PriceRule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'priceRules')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Performance $performance = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Zone $zone = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Tariff $tariff = null;

    #[ORM\Column]
    private int $amountCents = 0;

    public function getId(): ?int { return $this->id; }
    public function getPerformance(): ?Performance { return $this->performance; }
    public function setPerformance(?Performance $p): static { $this->performance = $p; return $this; }
    public function getZone(): ?Zone { return $this->zone; }
    public function setZone(?Zone $zone): static { $this->zone = $zone; return $this; }
    public function getTariff(): ?Tariff { return $this->tariff; }
    public function setTariff(?Tariff $tariff): static { $this->tariff = $tariff; return $this; }
    public function getAmountCents(): int { return $this->amountCents; }
    public function setAmountCents(int $amountCents): static { $this->amountCents = $amountCents; return $this; }
    public function __toString(): string
    {
        return sprintf('%s / %s : %s MAD', $this->zone?->getName(), $this->tariff?->getLabel(), number_format($this->amountCents / 100, 2));
    }
}

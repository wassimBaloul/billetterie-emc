<?php

namespace App\Entity;

use App\Enum\PerformanceStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Performance
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'performances')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Event $event = null;

    /** Configuration de salle utilisée (assis, fosse debout…). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?SeatingPlan $seatingPlan = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(enumType: PerformanceStatus::class, length: 20)]
    private PerformanceStatus $status = PerformanceStatus::OnSale;

    /** @var Collection<int, PriceRule> */
    #[ORM\OneToMany(targetEntity: PriceRule::class, mappedBy: 'performance', cascade: ['persist'], orphanRemoval: true)]
    private Collection $priceRules;

    public function __construct()
    {
        $this->priceRules = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): ?Event { return $this->event; }
    public function setEvent(?Event $event): static { $this->event = $event; return $this; }
    public function getSeatingPlan(): ?SeatingPlan { return $this->seatingPlan; }
    public function setSeatingPlan(?SeatingPlan $plan): static { $this->seatingPlan = $plan; return $this; }
    public function getStartsAt(): ?\DateTimeImmutable { return $this->startsAt; }
    public function setStartsAt(\DateTimeImmutable $startsAt): static { $this->startsAt = $startsAt; return $this; }
    public function getStatus(): PerformanceStatus { return $this->status; }
    public function setStatus(PerformanceStatus $status): static { $this->status = $status; return $this; }
    /** @return Collection<int, PriceRule> */
    public function getPriceRules(): Collection { return $this->priceRules; }
    public function __toString(): string
    {
        return ($this->event?->getTitle() ?? '') . ' — ' . ($this->startsAt?->format('d/m/Y H:i') ?? '');
    }
}

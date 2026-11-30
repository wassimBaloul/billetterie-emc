<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Zone
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'zones')]
    #[ORM\JoinColumn(nullable: false)]
    private ?SeatingPlan $seatingPlan = null;

    #[ORM\Column(length: 100)]
    private string $name = '';

    #[ORM\Column(name: 'position', options: ['default' => 0])]
    private int $position = 0;

    /** Zone debout (fosse) : places générées sans position précise. */
    #[ORM\Column(options: ['default' => false])]
    private bool $standing = false;

    /** @var Collection<int, Seat> */
    #[ORM\OneToMany(targetEntity: Seat::class, mappedBy: 'zone', cascade: ['persist'])]
    private Collection $seats;

    public function __construct()
    {
        $this->seats = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getSeatingPlan(): ?SeatingPlan { return $this->seatingPlan; }
    public function setSeatingPlan(?SeatingPlan $plan): static { $this->seatingPlan = $plan; return $this; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }
    public function isStanding(): bool { return $this->standing; }
    public function setStanding(bool $standing): static { $this->standing = $standing; return $this; }
    /** @return Collection<int, Seat> */
    public function getSeats(): Collection { return $this->seats; }
    public function __toString(): string { return ($this->seatingPlan?->getName() ?? '') . ' / ' . $this->name; }
}

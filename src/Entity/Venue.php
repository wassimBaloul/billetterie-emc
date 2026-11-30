<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Venue
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    private string $name = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $address = null;

    /** @var Collection<int, SeatingPlan> */
    #[ORM\OneToMany(targetEntity: SeatingPlan::class, mappedBy: 'venue', cascade: ['persist'])]
    private Collection $seatingPlans;

    public function __construct()
    {
        $this->seatingPlans = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }
    public function getAddress(): ?string { return $this->address; }
    public function setAddress(?string $address): static { $this->address = $address; return $this; }
    /** @return Collection<int, SeatingPlan> */
    public function getSeatingPlans(): Collection { return $this->seatingPlans; }
    public function __toString(): string { return $this->name; }
}

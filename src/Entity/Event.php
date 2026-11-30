<?php

namespace App\Entity;

use App\Enum\EventType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Event
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    private string $title = '';

    #[ORM\Column(enumType: EventType::class, length: 20)]
    private EventType $type = EventType::Concert;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** @var Collection<int, Performance> */
    #[ORM\OneToMany(targetEntity: Performance::class, mappedBy: 'event', cascade: ['persist'])]
    #[ORM\OrderBy(['startsAt' => 'ASC'])]
    private Collection $performances;

    public function __construct()
    {
        $this->performances = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = $title; return $this; }
    public function getType(): EventType { return $this->type; }
    public function setType(EventType $type): static { $this->type = $type; return $this; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }
    /** @return Collection<int, Performance> */
    public function getPerformances(): Collection { return $this->performances; }
    public function __toString(): string { return $this->title; }
}

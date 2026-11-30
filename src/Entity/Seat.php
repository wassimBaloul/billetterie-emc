<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_seat_position', columns: ['zone_id', 'row_label', 'number'])]
class Seat
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'seats')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Zone $zone = null;

    /** "row" est un mot réservé MySQL 8 : colonne nommée row_label. */
    #[ORM\Column(name: 'row_label', length: 10)]
    private string $rowLabel = '';

    #[ORM\Column]
    private int $number = 0;

    /** Coordonnées pour le plan de salle (null en zone debout). */
    #[ORM\Column(nullable: true)]
    private ?int $x = null;

    #[ORM\Column(nullable: true)]
    private ?int $y = null;

    public function getId(): ?int { return $this->id; }
    public function getZone(): ?Zone { return $this->zone; }
    public function setZone(?Zone $zone): static { $this->zone = $zone; return $this; }
    public function getRowLabel(): string { return $this->rowLabel; }
    public function setRowLabel(string $rowLabel): static { $this->rowLabel = $rowLabel; return $this; }
    public function getNumber(): int { return $this->number; }
    public function setNumber(int $number): static { $this->number = $number; return $this; }
    public function getX(): ?int { return $this->x; }
    public function setX(?int $x): static { $this->x = $x; return $this; }
    public function getY(): ?int { return $this->y; }
    public function setY(?int $y): static { $this->y = $y; return $this; }
    public function getLabel(): string { return sprintf('%s%d', $this->rowLabel, $this->number); }
    public function __toString(): string { return ($this->zone?->getName() ?? '') . ' ' . $this->getLabel(); }
}

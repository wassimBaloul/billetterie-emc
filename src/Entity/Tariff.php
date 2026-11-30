<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_tariff_code', columns: ['code'])]
class Tariff
{
    public const FULL = 'full';
    public const REDUCED = 'reduced';
    public const GROUP = 'group';
    public const INVITATION = 'invitation';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    private string $code = '';

    #[ORM\Column(length: 100)]
    private string $label = '';

    /** Nombre minimal de billets pour le tarif groupe (null = pas de seuil). */
    #[ORM\Column(nullable: true)]
    private ?int $groupThreshold = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $requiresProof = false;

    /** Réservé au personnel (guichetier, administrateur) : invitation. */
    #[ORM\Column(options: ['default' => false])]
    private bool $staffOnly = false;

    public function getId(): ?int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function setCode(string $code): static { $this->code = $code; return $this; }
    public function getLabel(): string { return $this->label; }
    public function setLabel(string $label): static { $this->label = $label; return $this; }
    public function getGroupThreshold(): ?int { return $this->groupThreshold; }
    public function setGroupThreshold(?int $t): static { $this->groupThreshold = $t; return $this; }
    public function isRequiresProof(): bool { return $this->requiresProof; }
    public function setRequiresProof(bool $v): static { $this->requiresProof = $v; return $this; }
    public function isStaffOnly(): bool { return $this->staffOnly; }
    public function setStaffOnly(bool $v): static { $this->staffOnly = $v; return $this; }
    public function __toString(): string { return $this->label; }
}

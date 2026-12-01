<?php

namespace App\Tests\Support;

use App\Entity\Performance;
use App\Entity\Seat;
use App\Entity\Tariff;
use App\Entity\User;
use App\Entity\Zone;

/** Données minimales d'un test : une zone, quelques places, une représentation en vente, des tarifs et des comptes. */
final class Scenario
{
    public Performance $performance;
    public Zone $zone;

    /** @var list<Seat> */
    public array $seats = [];

    /** @var array<string, Tariff> indexés par code (Tariff::FULL, Tariff::REDUCED…) */
    public array $tariffs = [];

    public User $client;
    public User $otherClient;
    public User $boxOffice;
    public User $admin;

    /** Identifiant du Seat à la position $index (0 = première place). */
    public function seatId(int $index): int
    {
        return $this->seats[$index]->getId();
    }
}

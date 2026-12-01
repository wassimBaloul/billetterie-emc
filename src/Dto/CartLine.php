<?php

namespace App\Dto;

use App\Entity\Tariff;

/** Une ligne du panier : la place choisie (Seat, pas PerformanceSeat) et son tarif. */
final readonly class CartLine
{
    public function __construct(
        public int $seatId,
        public Tariff $tariff,
    ) {
    }
}

<?php

namespace App\Service\Sheets;

/** Écriture dans un classeur Google Sheets. Isolé derrière une interface pour pouvoir tester sans réseau. */
interface SheetsClientInterface
{
    /** Vrai si l'identifiant du classeur et la clé du compte de service sont renseignés. */
    public function isConfigured(): bool;

    /**
     * Remplace tout le contenu d'un onglet (créé s'il n'existe pas) par ces lignes.
     * Les valeurs sont écrites telles quelles, jamais interprétées comme des formules.
     *
     * @param list<list<string|int|float>> $rows
     *
     * @throws \RuntimeException en cas d'échec (réseau, droits, clé invalide)
     */
    public function replaceTab(string $tab, array $rows): void;
}

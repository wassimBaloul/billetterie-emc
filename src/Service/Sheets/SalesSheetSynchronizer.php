<?php

namespace App\Service\Sheets;

/**
 * Pousse un instantané complet des ventes dans le classeur.
 *
 * Les onglets sont réécrits en entier à chaque passage : relancer la synchronisation ne peut donc
 * ni dupliquer une vente, ni en oublier une, et une annulation se répercute toute seule.
 */
final class SalesSheetSynchronizer
{
    public function __construct(
        private readonly SalesSheetExporter $exporter,
        private readonly SheetsClientInterface $client,
    ) {
    }

    /** @return array{tickets:int, performances:int} */
    public function sync(): array
    {
        $sales = $this->exporter->salesRows();
        $summary = $this->exporter->summaryRows();

        $this->client->replaceTab(SalesSheetExporter::TAB_SALES, $sales);
        $this->client->replaceTab(SalesSheetExporter::TAB_SUMMARY, $summary);

        return ['tickets' => \count($sales) - 1, 'performances' => max(0, \count($summary) - 6)];
    }
}

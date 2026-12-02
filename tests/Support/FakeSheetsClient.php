<?php

namespace App\Tests\Support;

use App\Service\Sheets\SheetsClientInterface;

/** Faux classeur en mémoire : garde le dernier contenu écrit dans chaque onglet. */
final class FakeSheetsClient implements SheetsClientInterface
{
    /** @var array<string, list<list<string|int|float>>> */
    public array $tabs = [];
    public int $writes = 0;

    public function __construct(private readonly bool $configured = true, private readonly ?\Throwable $failure = null)
    {
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function replaceTab(string $tab, array $rows): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }
        $this->tabs[$tab] = $rows;
        ++$this->writes;
    }
}

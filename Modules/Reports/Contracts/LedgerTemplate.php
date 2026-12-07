<?php

namespace Modules\Reports\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

interface LedgerTemplate
{
    public function key(): string;

    public function title(): string;

    public function disclaimer(): string;

    /**
     * Ordered column descriptors for preview, Excel export, and A4 PDF/print rendering.
     *
     * @return array<int, array{key: string, label: string, align?: string, type?: string}>
     */
    public function columns(): array;

    /**
     * Chronological ledger rows within [$from, $to].
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(CarbonInterface $from, CarbonInterface $to): Collection;

    /**
     * Column totals computed from $rows, keyed by column key.
     *
     * @param Collection<int, array<string, mixed>> $rows
     * @return array<string, int|float|string>
     */
    public function totals(Collection $rows): array;
}

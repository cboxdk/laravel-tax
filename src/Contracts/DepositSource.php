<?php

declare(strict_types=1);

namespace Cbox\Tax\Contracts;

use Cbox\Tax\ValueObjects\TaxAssessment;
use Cbox\Tax\ValueObjects\TaxQuery;

/**
 * Puts the deposit a container carries on its supply: Danish pant, German Pfand.
 *
 * Separate from {@see FlatChargeSource} because a deposit is owed PER ITEM, on a line
 * of a document as much as on a supply on its own, and a document line is assessed
 * without the per-supply charges (a per-delivery fee charged once per line was the
 * bug that rule fixed). And separate because a deposit can turn on a fact nobody
 * stated — the container's material, volume or reuse — which a charge source cannot
 * report: this one returns the assessment, flagged where it cannot decide.
 */
interface DepositSource
{
    public function withDeposits(TaxQuery $query, TaxAssessment $assessment): TaxAssessment;
}

<?php

declare(strict_types=1);

namespace Cbox\Tax\Register\Sources;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Cbox\Tax\Contracts\DepositSource;
use Cbox\Tax\Contracts\RegisterData;
use Cbox\Tax\Enums\CustomerType;
use Cbox\Tax\Enums\JurisdictionLevel;
use Cbox\Tax\Enums\RateLimit;
use Cbox\Tax\Enums\TaxTreatment;
use Cbox\Tax\Exceptions\UnresolvedTaxRule;
use Cbox\Tax\Register\Reader\CategoryMap;
use Cbox\Tax\Register\Reader\RateResolver;
use Cbox\Tax\Register\Reader\Shape;
use Cbox\Tax\ValueObjects\DecisionFacts;
use Cbox\Tax\ValueObjects\FlatCharge;
use Cbox\Tax\ValueObjects\TaxAssessment;
use Cbox\Tax\ValueObjects\TaxQuery;

/**
 * The deposits the register files, put on the supply they reach: a `deposit` row per
 * class of container, an amount per container (Denmark's pantbekendtgørelse: 1.00,
 * 1.50 or 3.00 kr. "inklusiv moms").
 *
 * ONE CHARGE PER LINE, the amount times the quantity, in the place the supply is
 * taxed. Nothing is guessed:
 *
 * - a container the facts do not place in a class is charged nothing and flagged
 *   ({@see RateLimit::DepositUnsettled}); the caller states the container;
 * - two classes answering one container with different amounts is refused, because
 *   the register files them to partition the containers;
 * - a sale on which the seller charges no tax (reverse charge, export, a supply
 *   outside the scope), or priced in another currency than the deposit, is charged
 *   nothing and flagged ({@see RateLimit::DepositUnpriced}): whether the deposit is
 *   owed there is not read yet;
 * - the VAT inside the deposit is stated only where the row says the place counts it
 *   in the taxable amount: at the line's rate (`vat: included_at_line_rate`), or at a
 *   rate of its own whatever the goods' rate (`vat: included_at_fixed_rate` with
 *   `vatPercentage`; Finland's 25,5 % on refundable containers), the latter only on a
 *   sale taxed at the standard treatment; or where the row states the amount BEFORE
 *   VAT (`vat: in_base_at_line_rate`), the line's VAT is added on top and the charge
 *   is that sum. A row that does not say, names a fixed rate without a percentage, or
 *   names a treatment this package does not know, is charged as published and flagged
 *   ({@see RateLimit::DepositVatUnstated}).
 *
 * A `packaging_levy` row puts nothing on the sale whatever its `vat` says: the
 * producer's levy is already in the price, so the line's VAT already falls on it
 * (`in_base_at_line_rate`: Belgium's verpakkingsheffing, Denmark's emballageafgift).
 * Nor does a `minimum_price` row (Denmark's 4 kr. a carrier bag, Bulgaria's floor on
 * single-use plastic): it is the least the seller may ask, never a charge.
 *
 * The same reading puts a `carrier_bag_levy` (Ireland's 0,22 EUR a plastic bag) and a
 * `single_use_plastic_levy` (Poland's opłata on cups and food containers) on the line,
 * each its own charge (`ie_carrier_bag_levy`, `pl_single_use_plastic_levy`). A deposit
 * stated as a percentage of the item's price (Romania's 10 % on car batteries) is that
 * share of the line's gross.
 */
readonly class RegisterDeposits implements DepositSource
{
    /** The outcomes on which the seller charges the place's tax, and so its deposit. */
    private const array CHARGED = [TaxTreatment::Standard, TaxTreatment::ZeroRated, TaxTreatment::Exempt];

    /**
     * The row types charged to the buyer per item, and what an invoice calls them
     * (register schema 2.11). A `packaging_levy` and a `minimum_price` are not here:
     * neither adds anything to the sale.
     */
    private const array CHARGED_TYPES = ['deposit' => 'deposit', 'carrier_bag_levy' => 'carrier bag levy', 'single_use_plastic_levy' => 'single-use plastic levy'];

    /** The `vat` values this package reads on a deposit row (register schema 2.10). */
    private const array VAT_TREATMENTS = ['included_at_line_rate', 'outside_scope', 'included_at_fixed_rate', 'in_base_at_line_rate'];

    public function __construct(
        private RegisterData $dataset,
        private RateResolver $resolver = new RateResolver,
    ) {}

    public function withDeposits(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        if (! $this->dataset->isInstalled()) {
            return $assessment;
        }

        // Evidence nobody stated is evidence not held, as for an exemption certificate:
        // a German deposit is spared only on the buyer's export declaration (VerpackDG
        // § 46 Abs. 4 Nr. 1), a battery deposit only when the old battery is handed in.
        // And an item is a carrier bag, a car battery or a single-use plastic item only
        // when the caller says so: those rows file on all goods, and reading every other
        // line as undecided would flag every sale in the place.
        $facts = $query->establishedFacts()
            ->withDefault('evidence.containersNotForFinalConsumersInTheState', false)
            ->withDefault('evidence.oldBatteryReturnedAtPurchase', false)
            ->withDefault('sale.buyerIsAnEntrepreneur', $query->customer === CustomerType::Business)
            ->withDefault('packaging.isCarrierBag', false)
            ->withDefault('packaging.isSingleUsePlastic', false)
            ->withDefault('product.isSliBattery', false);

        foreach (self::CHARGED_TYPES as $type => $label) {
            $assessment = $this->charge($query, $assessment, $facts, $type, $label);
        }

        return $assessment;
    }

    /** One type's charge on the supply, beside the ones already on it. */
    private function charge(TaxQuery $query, TaxAssessment $assessment, DecisionFacts $facts, string $type, string $label): TaxAssessment
    {
        $key = $query->categoryKey ?? CategoryMap::keyFor($query->category);
        $applies = [];
        $unsettled = false;
        $code = null;

        foreach ($this->dataset->codesForCountry($assessment->placeOfSupply->country->value, $query->on()) as $candidate) {
            if (! $this->dataset->carries($candidate)) {
                continue;
            }

            $read = $this->resolver->deposits($this->dataset->ratesFor($candidate), $key, $query->commodityCode, $query->on(), $facts, $type);

            if ($read['applies'] !== []) {
                $applies = [...$applies, ...$read['applies']];
                $code ??= $candidate;
            }

            $unsettled = $unsettled || $read['unsettled'] !== [];
        }

        if ($applies === []) {
            return $unsettled ? $this->flag($assessment, RateLimit::DepositUnsettled) : $assessment;
        }

        $amounts = array_values(array_unique(array_map(static function (array $rate): string {
            $unit = Shape::map($rate['perUnit'] ?? null);
            $percentage = Shape::text($rate['percentage'] ?? null);

            return $unit === [] && is_numeric($percentage)
                ? $percentage.' %'
                : (Shape::text($unit['amount'] ?? null) ?? '').' '.(Shape::text($unit['currency'] ?? null) ?? '');
        }, $applies)));

        if (count($amounts) > 1) {
            throw new UnresolvedTaxRule(sprintf(
                'The register files more than one %s for this item (%s); none is charged rather than either.',
                strtolower($label),
                implode(', ', $amounts),
            ));
        }

        [$amount, $currency] = explode(' ', $amounts[0]);

        if (! in_array($assessment->treatment, self::CHARGED, true)) {
            return $this->flag($assessment, RateLimit::DepositUnpriced);
        }

        if ($currency === '%') {
            // A share of the item's own sale price (Romania's depozit on car batteries:
            // 10 % of the price the final consumer pays), on the price as charged.
            $currency = $assessment->gross->getCurrency()->getCurrencyCode();
            $charge = $assessment->gross->abs()->multipliedBy(BigDecimal::of($amount)->dividedBy(100, 10), RoundingMode::HalfUp);
        } elseif (! is_numeric($amount) || $currency !== $query->amount->getCurrency()->getCurrencyCode()) {
            return $this->flag($assessment, RateLimit::DepositUnpriced);
        } else {
            $charge = Money::of($amount, $currency)->multipliedBy($query->quantity);
        }

        $charge = $query->amount->isNegative() ? $charge->negated() : $charge;
        $vat = Shape::text($applies[0]['vat'] ?? null);
        $included = null;

        if ($vat === 'included_at_line_rate') {
            $percentage = $assessment->rate?->effectivePercentage();
            $included = $percentage === null || $percentage->isZero()
                ? Money::zero($currency)
                : $charge->multipliedBy($percentage)->dividedBy($percentage->plus(100), RoundingMode::HalfUp);
        }

        if ($vat === 'in_base_at_line_rate') {
            $percentage = $assessment->rate?->effectivePercentage();
            $included = $percentage === null || $percentage->isZero()
                ? Money::zero($currency)
                : $charge->multipliedBy($percentage)->dividedBy(100, RoundingMode::HalfUp);
            $charge = $charge->plus($included);
        }

        if ($vat === 'included_at_fixed_rate') {
            $own = Shape::text($applies[0]['vatPercentage'] ?? null);

            if (! is_numeric($own)) {
                $vat = null;
            } else {
                $included = $assessment->treatment === TaxTreatment::Standard
                    ? $charge->multipliedBy($own)->dividedBy(BigDecimal::of($own)->plus(100), RoundingMode::HalfUp)
                    : Money::zero($currency);
            }
        }

        $assessment = $assessment->with(charges: [...$assessment->charges, new FlatCharge(
            strtolower($assessment->placeOfSupply->country->value).'_'.$type,
            (Shape::text(Shape::map($this->dataset->jurisdiction((string) $code))['name'] ?? null) ?? (string) $code).' '.$label,
            $charge,
            JurisdictionLevel::Country,
            true,
            $included,
        )]);

        return in_array($vat, self::VAT_TREATMENTS, true) ? $assessment : $this->flag($assessment, RateLimit::DepositVatUnstated);
    }

    /** Flag the assessment, without hiding a limit it already carries. */
    private function flag(TaxAssessment $assessment, RateLimit $limit): TaxAssessment
    {
        return $assessment->limitedBy === null ? $assessment->with(limitedBy: $limit) : $assessment;
    }
}
